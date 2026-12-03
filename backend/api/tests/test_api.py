import hashlib
from datetime import datetime, timezone
from urllib.parse import urlparse

from sqlalchemy import select

from app import config
from app.db import SessionLocal
from app.main import decrypt_credential
from app.models import JokiCategory, JokiPackage, Order, OrderGameAccount, Payment


def seed_catalog():
    with SessionLocal() as db:
        category = JokiCategory(
            name="Joki Explore Map",
            slug="joki-explore-map",
            description="Mondstadt sampai Snezhnaya",
            is_active=True,
        )
        db.add(category)
        db.flush()
        package = JokiPackage(
            category_id=category.id,
            name="Fontaine 100%",
            description="Eksplorasi Fontaine",
            price=175000,
            estimated_hours=60,
            is_active=True,
        )
        db.add(package)
        db.commit()
        return category.id, package.id


def auth(client, email="user@example.test"):
    client.post(
        "/api/v1/auth/register",
        json={
            "name": "Pengguna",
            "email": email,
            "password": "password123",
            "password_confirmation": "password123",
        },
    )
    response = client.post(
        "/api/v1/auth/login", json={"email": email, "password": "password123"}
    )
    assert response.status_code == 200, response.text
    token = response.json()["data"]["token"]
    return {"Authorization": f"Bearer {token}"}


def create_order(client, headers, package_id, with_attachment=True):
    files = {}
    if with_attachment:
        files = {"attachment": ("bukti.png", b"fake-image", "image/png")}
    response = client.post(
        "/api/v1/orders",
        headers=headers,
        data={
            "package_id": str(package_id),
            "uid": "819204512",
            "server": "asia",
            "game_username": "traveler@example.test",
            "game_password": "rahasia-game",
            "notes": "Jangan pakai fragile resin",
            "accept_disclaimer": "1",
        },
        files=files,
    )
    assert response.status_code == 201, response.text
    return response.json()["data"]


def test_auth_catalog_and_profile(client):
    category_id, package_id = seed_catalog()

    response = client.post(
        "/api/v1/auth/register",
        json={
            "name": "Zean",
            "email": "zean@example.test",
            "password": "password123",
            "password_confirmation": "password123",
        },
    )
    assert response.status_code == 201
    assert response.json()["data"]["email"] == "zean@example.test"

    duplicate = client.post(
        "/api/v1/auth/register",
        json={
            "name": "Zean",
            "email": "zean@example.test",
            "password": "password123",
            "password_confirmation": "password123",
        },
    )
    assert duplicate.status_code == 422

    bad = client.post(
        "/api/v1/auth/login",
        json={"email": "zean@example.test", "password": "salah-password"},
    )
    assert bad.status_code == 422

    headers = auth(client, "zean@example.test")
    assert client.get("/api/v1/me", headers=headers).json()["data"]["name"] == "Zean"

    categories = client.get("/api/v1/categories", headers=headers).json()["data"]
    assert categories[0]["slug"] == "joki-explore-map"
    assert categories[0]["id"] == category_id

    packages = client.get(
        "/api/v1/categories/joki-explore-map/packages", headers=headers
    ).json()["data"]
    assert packages[0]["price"] == 175000
    assert packages[0]["id"] == package_id

    detail = client.get(f"/api/v1/packages/{package_id}", headers=headers)
    assert detail.status_code == 200
    assert detail.json()["data"]["estimated_hours"] == 60

    updated = client.patch(
        "/api/v1/me",
        headers=headers,
        json={"name": "Zean Baru", "email": "zean2@example.test"},
    )
    assert updated.status_code == 200
    assert updated.json()["data"]["email_verified"] is False

    changed = client.put(
        "/api/v1/me/password",
        headers=headers,
        json={
            "current_password": "password123",
            "password": "password456",
            "password_confirmation": "password456",
        },
    )
    assert changed.status_code == 200
    assert (
        client.post(
            "/api/v1/auth/login",
            json={"email": "zean2@example.test", "password": "password456"},
        ).status_code
        == 200
    )


def test_order_payment_chat_invoice_and_notifications(client):
    _, package_id = seed_catalog()
    headers = auth(client)

    order = create_order(client, headers, package_id)
    assert order["uid"] == "819204512"
    assert order["server"] == "asia"
    assert order["payment"] is None
    assert order["expires_at"] is not None
    assert order["created_at"].endswith("+07:00")
    order_no = order["order_no"]

    with SessionLocal() as db:
        stored = db.scalar(select(Order).where(Order.order_no == order_no))
        game = db.get(OrderGameAccount, stored.id)
        credential = decrypt_credential(bytes(game.credential_encrypted))
        assert credential == {
            "username": "traveler@example.test",
            "password": "rahasia-game",
        }

    listed = client.get("/api/v1/orders", headers=headers).json()["data"]
    assert listed[0]["order_no"] == order_no
    detail = client.get(f"/api/v1/orders/{order_no}", headers=headers)
    assert detail.status_code == 200
    assert detail.json()["data"]["package"]["name"] == "Fontaine 100%"

    queue = client.get(f"/api/v1/orders/{order_no}/queue", headers=headers).json()["data"]
    assert queue["status"] == "pending_payment"
    assert queue["position"] is None

    info = client.get("/api/v1/payments/manual-info", headers=headers).json()["data"]
    assert info == {
        "bank_name": "BCA",
        "account_number": "1234567890",
        "account_name": "Paiminstore",
    }

    proof = client.post(
        f"/api/v1/orders/{order_no}/payments/manual",
        headers=headers,
        files={"proof": ("transfer.png", b"proof", "image/png")},
    )
    assert proof.status_code == 201, proof.text
    assert proof.json()["data"]["status"] == "pending"
    duplicate = client.post(
        f"/api/v1/orders/{order_no}/payments/manual",
        headers=headers,
        files={"proof": ("transfer2.png", b"proof2", "image/png")},
    )
    assert duplicate.status_code == 422

    status = client.get(f"/api/v1/orders/{order_no}/payment", headers=headers).json()["data"]
    assert status["status"] == "pending"
    assert status["method"] == "manual"

    # Admin panel (Laravel) approves: payment paid, order queued.
    with SessionLocal() as db:
        stored = db.scalar(select(Order).where(Order.order_no == order_no))
        payment = db.scalar(select(Payment).where(Payment.order_id == stored.id))
        payment.status = "paid"
        payment.paid_at = datetime.now(timezone.utc)
        stored.status = "queued"
        stored.paid_at = datetime.now(timezone.utc)
        db.commit()

    queue = client.get(f"/api/v1/orders/{order_no}/queue", headers=headers).json()["data"]
    assert queue["status"] == "queued"
    assert queue["position"] == 1
    assert queue["orders_ahead"] == 0

    link = client.get(f"/api/v1/orders/{order_no}/invoice-link", headers=headers)
    assert link.status_code == 200
    parsed = urlparse(link.json()["data"]["url"])
    pdf = client.get(parsed.path + "?" + parsed.query)
    assert pdf.status_code == 200
    assert pdf.headers["content-type"] == "application/pdf"
    assert pdf.content.startswith(b"%PDF-1.4")
    assert order_no.encode() in pdf.content

    empty = client.post("/api/v1/chat/messages", headers=headers, data={})
    assert empty.status_code == 422
    sent = client.post(
        "/api/v1/chat/messages",
        headers=headers,
        data={"body": "Halo admin", "order_no": order_no},
    )
    assert sent.status_code == 201, sent.text
    assert sent.json()["data"]["sender"] == "user"
    assert sent.json()["data"]["order_no"] == order_no
    assert client.get("/api/v1/chat/unread-count", headers=headers).json()["data"]["count"] == 0
    messages = client.get("/api/v1/chat/messages", headers=headers).json()["data"]
    assert messages[-1]["body"] == "Halo admin"
    assert client.post("/api/v1/chat/read", headers=headers).status_code == 200

    # A notification inserted by Laravel's admin action is readable here.
    with SessionLocal() as db:
        from app.main import notify_user

        stored = db.scalar(select(Order).where(Order.order_no == order_no))
        notify_user(db, stored.user_id, "Pembayaran diterima", "Sudah masuk antrean.", order_no)
        db.commit()

    notes = client.get("/api/v1/notifications", headers=headers).json()["data"]
    assert notes[0]["title"] == "Pembayaran diterima"
    assert client.get("/api/v1/notifications/unread-count", headers=headers).json()["data"]["count"] == 1
    note_id = notes[0]["id"]
    assert client.post(f"/api/v1/notifications/{note_id}/read", headers=headers).status_code == 200
    assert client.get("/api/v1/notifications/unread-count", headers=headers).json()["data"]["count"] == 0


def test_gateway_requires_configuration(client, monkeypatch):
    _, package_id = seed_catalog()
    headers = auth(client)
    order = create_order(client, headers, package_id, with_attachment=False)
    monkeypatch.setattr(config, "MIDTRANS_SERVER_KEY", "")
    monkeypatch.setattr(config, "MIDTRANS_CLIENT_KEY", "")
    response = client.post(
        f"/api/v1/orders/{order['order_no']}/payments/gateway", headers=headers
    )
    assert response.status_code == 422
    assert "belum dikonfigurasi" in response.json()["message"]


def test_midtrans_webhook_is_idempotent(client):
    _, package_id = seed_catalog()
    headers = auth(client)
    order = create_order(client, headers, package_id, with_attachment=False)
    order_no = order["order_no"]

    with SessionLocal() as db:
        stored = db.scalar(select(Order).where(Order.order_no == order_no))
        db.add(
            Payment(
                order_id=stored.id,
                method="gateway",
                gateway_ref=order_no,
                amount=stored.total_amount,
                status="pending",
            )
        )
        db.commit()

    gross = str(order["total_amount"])
    signature = hashlib.sha512(
        f"{order_no}200{gross}{config.MIDTRANS_SERVER_KEY}".encode()
    ).hexdigest()
    payload = {
        "order_id": order_no,
        "status_code": "200",
        "gross_amount": gross,
        "transaction_status": "settlement",
        "fraud_status": "accept",
        "transaction_id": f"trx-{order_no}",
        "signature_key": signature,
    }
    first = client.post("/api/v1/payments/midtrans/webhook", json=payload)
    assert first.status_code == 200, first.text
    assert first.json()["changed"] is True

    second = client.post("/api/v1/payments/midtrans/webhook", json=payload)
    assert second.status_code == 200
    assert second.json()["changed"] is False

    wrong_gross = {**payload, "gross_amount": str(int(gross) + 1)}
    wrong_gross["signature_key"] = hashlib.sha512(
        f"{order_no}200{wrong_gross['gross_amount']}{config.MIDTRANS_SERVER_KEY}".encode()
    ).hexdigest()
    mismatch = client.post("/api/v1/payments/midtrans/webhook", json=wrong_gross)
    assert mismatch.status_code == 422

    detail = client.get(f"/api/v1/orders/{order_no}", headers=headers).json()["data"]
    assert detail["status"] == "queued"
    assert detail["payment"] == {"method": "gateway", "status": "paid"}
    assert client.get("/api/v1/notifications/unread-count", headers=headers).json()["data"]["count"] == 1
