"""FastAPI mobile API for Paiminstore.

Laravel keeps the admin panel and owns the PostgreSQL schema. This service
implements the `/api/v1` contract used by the Flutter app and issues its own
JWT bearer tokens, so the mobile app does not depend on Sanctum.
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import json
import math
import os
import re
import secrets
import string
import time
import uuid
from datetime import datetime, timedelta
from decimal import Decimal, InvalidOperation
from pathlib import Path
from typing import Any, NoReturn
from urllib.parse import quote
from zoneinfo import ZoneInfo

import bcrypt
import httpx
import jwt
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from fastapi import Depends, FastAPI, File, Form, HTTPException, Request, UploadFile
from fastapi.exceptions import RequestValidationError
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse, Response
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer
from fastapi.staticfiles import StaticFiles
from pydantic import BaseModel, Field
from sqlalchemy import and_, func, or_, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session, joinedload

from . import config
from .db import SessionLocal, get_db
from .models import (
    Conversation,
    JokiCategory,
    JokiPackage,
    Message,
    Notification,
    Order,
    OrderGameAccount,
    Payment,
    User,
    utcnow_naive,
)

USER_TYPE = r"App\Models\User"
SERVER_VALUES = {"asia", "america", "europe", "twhkmo"}
IMAGE_TYPES = {"image/jpeg", "image/png", "image/webp", "image/gif"}
MAX_UPLOAD = 5 * 1024 * 1024
EMAIL_RE = re.compile(r"^[^@\s]+@[^@\s]+\.[^@\s]+$")
APP_TZ = ZoneInfo(config.APP_TIMEZONE)

app = FastAPI(title="Paiminstore Mobile API", version="1.0.0")
app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)

config.STORAGE_DIR.mkdir(parents=True, exist_ok=True)
app.mount("/storage", StaticFiles(directory=str(config.STORAGE_DIR)), name="storage")

bearer = HTTPBearer(auto_error=False)


# ---------------------------------------------------------------- errors / time
@app.exception_handler(RequestValidationError)
async def validation_error(_: Request, exc: RequestValidationError) -> JSONResponse:
    errors: dict[str, list[str]] = {}
    for item in exc.errors():
        parts = [str(p) for p in item.get("loc", ()) if p not in {"body", "query", "path"}]
        field = ".".join(parts) or "request"
        errors.setdefault(field, []).append(item.get("msg", "Nilai tidak valid"))
    first = next(iter(errors.values()), ["Data tidak valid"])[0]
    return JSONResponse({"message": first, "errors": errors}, status_code=422)


@app.exception_handler(HTTPException)
async def http_error(_: Request, exc: HTTPException) -> JSONResponse:
    detail = exc.detail
    if isinstance(detail, dict):
        body: dict[str, Any] = detail
    else:
        body = {"message": str(detail)}
    if exc.status_code == 401:
        body.setdefault("message", "Unauthenticated.")
        body.setdefault("data", None)
    return JSONResponse(body, status_code=exc.status_code)


def iso(value: datetime | None) -> str | None:
    if value is None:
        return None
    if value.tzinfo is None:
        value = value.replace(tzinfo=APP_TZ)
    return value.astimezone(APP_TZ).isoformat(timespec="seconds")


def now_aware() -> datetime:
    return datetime.now(APP_TZ)


def fail(status: int, message: str) -> NoReturn:
    raise HTTPException(status_code=status, detail=message)


# ---------------------------------------------------------------- auth helpers
def hash_password(password: str) -> str:
    return bcrypt.hashpw(password.encode(), bcrypt.gensalt()).decode()


def check_password(password: str, hashed: str) -> bool:
    try:
        # Laravel/PHP bcrypt hashes use $2y$; Python's bcrypt uses $2b$.
        return bcrypt.checkpw(password.encode(), hashed.replace("$2y$", "$2b$").encode())
    except ValueError:
        return False


def make_token(user_id: int) -> str:
    payload = {
        "sub": str(user_id),
        "exp": now_aware() + timedelta(days=config.JWT_TTL_DAYS),
        "iat": now_aware(),
    }
    return jwt.encode(payload, config.JWT_SECRET, algorithm="HS256")


def current_user(
    credentials: HTTPAuthorizationCredentials | None = Depends(bearer),
    db: Session = Depends(get_db),
) -> User:
    if credentials is None or not credentials.credentials:
        fail(401, "Unauthenticated.")
    try:
        payload = jwt.decode(
            credentials.credentials, config.JWT_SECRET, algorithms=["HS256"]
        )
        user_id = int(payload["sub"])
    except (jwt.PyJWTError, KeyError, TypeError, ValueError):
        fail(401, "Unauthenticated.")
    user = db.get(User, user_id)
    if user is None:
        fail(401, "Unauthenticated.")
    if user.status == "banned":
        fail(403, "Akun Anda diblokir. Hubungi admin.")
    return user


def user_out(user: User) -> dict:
    return {
        "id": user.id,
        "name": user.name,
        "email": user.email,
        "email_verified": user.email_verified_at is not None,
        "role": user.role,
        "avatar_url": user.avatar_url,
        "show_on_leaderboard": bool(user.show_on_leaderboard),
    }


# ---------------------------------------------------------------- credentials
def credential_key() -> bytes:
    key = config.CREDENTIAL_KEY
    if key.startswith("base64:"):
        key = base64.b64decode(key[7:]).decode("latin-1")
    raw = key.encode("latin-1")
    if len(raw) != 32:
        raise RuntimeError("CREDENTIAL_KEY harus 32 byte (format base64:...).")
    return raw


def encrypt_credential(username: str, password: str) -> bytes:
    """Laravel format: v1:base64(iv[12] + tag[16] + ciphertext)."""
    plaintext = json.dumps(
        {"username": username, "password": password}, ensure_ascii=False
    ).encode()
    iv = os.urandom(12)
    sealed = AESGCM(credential_key()).encrypt(iv, plaintext, None)
    ciphertext, tag = sealed[:-16], sealed[-16:]
    return ("v1:" + base64.b64encode(iv + tag + ciphertext).decode()).encode()


def decrypt_credential(payload: bytes) -> dict:
    text = payload.decode()
    if not text.startswith("v1:"):
        raise ValueError("Format kredensial tidak dikenal")
    raw = base64.b64decode(text[3:])
    iv, tag, ciphertext = raw[:12], raw[12:28], raw[28:]
    return json.loads(AESGCM(credential_key()).decrypt(iv, ciphertext + tag, None))


# ---------------------------------------------------------------- serializers
def latest_payment(db: Session, order_id: int) -> Payment | None:
    return db.scalar(
        select(Payment)
        .where(Payment.order_id == order_id)
        .order_by(Payment.id.desc())
        .limit(1)
    )


def queue_position(db: Session, order: Order) -> int | None:
    if order.status != "queued":
        return None
    conditions = [Order.queue_priority > order.queue_priority]
    if order.paid_at is not None:
        conditions.append(
            and_(Order.queue_priority == order.queue_priority, Order.paid_at < order.paid_at)
        )
    ahead = db.scalar(
        select(func.count())
        .select_from(Order)
        .where(Order.status == "queued", or_(*conditions))
    )
    return int(ahead or 0) + 1


def order_out(db: Session, order: Order) -> dict:
    payment = latest_payment(db, order.id)
    package = db.get(JokiPackage, order.package_id)
    account = db.get(OrderGameAccount, order.id)
    expires = None
    if order.status == "pending_payment" and order.created_at is not None:
        created = order.created_at
        if created.tzinfo is None:
            created = created.replace(tzinfo=APP_TZ)
        expires = iso(created + timedelta(hours=24))
    return {
        "order_no": order.order_no,
        "status": order.status,
        "total_amount": int(order.total_amount or 0),
        "package": {"id": package.id, "name": package.name} if package else None,
        "queue_position": queue_position(db, order),
        "expires_at": expires,
        "created_at": iso(order.created_at),
        "uid": account.uid if account else None,
        "server": account.server if account else None,
        "payment": (
            {"method": payment.method, "status": payment.status} if payment else None
        ),
    }


def message_out(message: Message) -> dict:
    conversation = message.conversation
    return {
        "id": message.id,
        "body": message.body or "",
        "sender": "user" if message.sender_id == conversation.user_id else "admin",
        "order_no": message.order.order_no if message.order else None,
        "attachment_url": message.attachment_url,
        "created_at": iso(message.created_at),
        "read_at": iso(message.read_at),
    }


def notification_out(note: Notification) -> dict:
    try:
        data = json.loads(note.data)
    except (TypeError, ValueError):
        data = {}
    return {
        "id": str(note.id),
        "title": data.get("title", ""),
        "body": data.get("body", ""),
        "order_no": data.get("order_no"),
        "read_at": iso(note.read_at),
        "created_at": iso(note.created_at),
    }


def notify_user(db: Session, user_id: int, title: str, body: str, order_no: str | None) -> None:
    db.add(
        Notification(
            id=str(uuid.uuid4()),
            type=r"App\Notifications\OrderStatusNotification",
            notifiable_type=USER_TYPE,
            notifiable_id=user_id,
            data=json.dumps(
                {"title": title, "body": body, "order_no": order_no},
                ensure_ascii=False,
            ),
        )
    )


# ---------------------------------------------------------------- uploads
async def save_upload(file: UploadFile, folder: str) -> str:
    content = await file.read()
    if len(content) > MAX_UPLOAD:
        fail(422, "Ukuran gambar maksimal 5 MB")
    suffix = Path(file.filename or "").suffix.lower()
    if file.content_type not in IMAGE_TYPES and suffix not in {".jpg", ".jpeg", ".png", ".webp", ".gif"}:
        fail(422, "Lampiran harus berupa gambar")
    if not suffix:
        suffix = ".jpg"
    target = config.STORAGE_DIR / folder
    target.mkdir(parents=True, exist_ok=True)
    name = f"{secrets.token_hex(16)}{suffix}"
    (target / name).write_bytes(content)
    return f"{config.PUBLIC_URL}/storage/{folder}/{name}"


# ---------------------------------------------------------------- invoice PDF
def invoice_signature(order_no: str, expires: int) -> str:
    return hmac.new(
        config.INVOICE_SECRET.encode(),
        f"{order_no}:{expires}".encode(),
        hashlib.sha256,
    ).hexdigest()


def pdf_bytes(lines: list[str]) -> bytes:
    content = "BT /F1 12 Tf 50 800 Td "
    for line in lines:
        safe = line.encode("ascii", "replace").decode()
        safe = safe.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")
        content += f"({safe}) Tj 0 -20 Td "
    content += "ET"

    objects = {
        1: "<< /Type /Catalog /Pages 2 0 R >>",
        2: "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        3: (
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] "
            "/Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>"
        ),
        4: f"<< /Length {len(content)} >>\nstream\n{content}\nendstream",
        5: "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    }

    pdf = "%PDF-1.4\n"
    offsets: dict[int, int] = {}
    for number, obj in objects.items():
        offsets[number] = len(pdf)
        pdf += f"{number} 0 obj\n{obj}\nendobj\n"

    xref = len(pdf)
    pdf += f"xref\n0 {len(objects) + 1}\n0000000000 65535 f \n"
    for offset in offsets.values():
        pdf += f"{offset:010d} 00000 n \n"
    pdf += (
        f"trailer\n<< /Size {len(objects) + 1} /Root 1 0 R >>\n"
        f"startxref\n{xref}\n%%EOF"
    )
    return pdf.encode()


def order_is_paid(db: Session, order: Order) -> bool:
    payment = latest_payment(db, order.id)
    return (payment is not None and payment.status == "paid") or order.status in {
        "queued",
        "in_progress",
        "completed",
    }


# ---------------------------------------------------------------- schemas
class RegisterIn(BaseModel):
    name: str = Field(min_length=1, max_length=255)
    email: str = Field(min_length=3, max_length=255)
    password: str = Field(min_length=8, max_length=255)
    password_confirmation: str


class LoginIn(BaseModel):
    email: str
    password: str
    device_name: str | None = None


class ProfileIn(BaseModel):
    name: str | None = Field(default=None, min_length=1, max_length=255)
    email: str | None = Field(default=None, min_length=3, max_length=255)


class PasswordIn(BaseModel):
    current_password: str
    password: str = Field(min_length=8, max_length=255)
    password_confirmation: str


# ---------------------------------------------------------------- auth routes
@app.get("/health")
def health() -> dict:
    return {"status": "ok"}


@app.post("/api/v1/auth/register", status_code=201)
def register(data: RegisterIn, db: Session = Depends(get_db)) -> dict:
    email = data.email.strip()
    if not EMAIL_RE.match(email):
        fail(422, "Format email tidak valid")
    if data.password != data.password_confirmation:
        fail(422, "Konfirmasi password tidak sama")
    if db.scalar(select(User).where(User.email == email)):
        fail(422, "Email sudah terdaftar")
    user = User(
        name=data.name.strip(),
        email=email,
        password=hash_password(data.password),
        role="customer",
        status="active",
        show_on_leaderboard=True,
    )
    db.add(user)
    db.commit()
    db.refresh(user)
    return {"data": user_out(user)}


@app.post("/api/v1/auth/login")
def login(data: LoginIn, db: Session = Depends(get_db)) -> dict:
    user = db.scalar(select(User).where(User.email == data.email.strip()))
    if user is None or not check_password(data.password, user.password):
        fail(422, "Email atau password salah")
    if user.status == "banned":
        fail(403, "Akun Anda diblokir. Hubungi admin.")
    return {"data": {"token": make_token(user.id), "user": user_out(user)}}


@app.post("/api/v1/auth/logout")
def logout(_: User = Depends(current_user)) -> dict:
    return {"message": "Berhasil keluar"}


# ---------------------------------------------------------------- profile
@app.get("/api/v1/me")
def me(user: User = Depends(current_user)) -> dict:
    return {"data": user_out(user)}


@app.patch("/api/v1/me")
def update_me(
    data: ProfileIn,
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    if data.email is not None:
        email = data.email.strip()
        if not EMAIL_RE.match(email):
            fail(422, "Format email tidak valid")
        other = db.scalar(select(User).where(User.email == email, User.id != user.id))
        if other:
            fail(422, "Email sudah terdaftar")
        if email != user.email:
            user.email_verified_at = None
        user.email = email
    if data.name is not None:
        user.name = data.name.strip()
    db.commit()
    db.refresh(user)
    return {"data": user_out(user)}


@app.put("/api/v1/me/password")
def change_password(
    data: PasswordIn,
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    if not check_password(data.current_password, user.password):
        fail(422, "Password lama salah")
    if data.password != data.password_confirmation:
        fail(422, "Konfirmasi password tidak sama")
    user.password = hash_password(data.password)
    db.commit()
    return {"message": "Password berhasil diubah"}


# ---------------------------------------------------------------- catalog
@app.get("/api/v1/categories")
def categories(
    _: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    rows = db.scalars(
        select(JokiCategory)
        .where(JokiCategory.is_active.is_(True))
        .order_by(JokiCategory.id)
    ).all()
    return {
        "data": [
            {
                "id": row.id,
                "name": row.name,
                "slug": row.slug,
                "description": row.description,
            }
            for row in rows
        ]
    }


@app.get("/api/v1/categories/{slug}/packages")
def packages(
    slug: str, _: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    category = db.scalar(
        select(JokiCategory).where(
            JokiCategory.slug == slug, JokiCategory.is_active.is_(True)
        )
    )
    if category is None:
        fail(404, "Kategori tidak ditemukan")
    rows = db.scalars(
        select(JokiPackage)
        .where(JokiPackage.category_id == category.id, JokiPackage.is_active.is_(True))
        .order_by(JokiPackage.id)
    ).all()
    return {
        "data": [
            {
                "id": row.id,
                "category_id": row.category_id,
                "name": row.name,
                "description": row.description,
                "price": int(row.price),
                "estimated_hours": int(row.estimated_hours),
            }
            for row in rows
        ]
    }


@app.get("/api/v1/packages/{package_id}")
def package(
    package_id: int, _: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    row = db.scalar(
        select(JokiPackage)
        .join(JokiCategory)
        .where(
            JokiPackage.id == package_id,
            JokiPackage.is_active.is_(True),
            JokiCategory.is_active.is_(True),
        )
    )
    if row is None:
        fail(404, "Paket tidak ditemukan")
    return {
        "data": {
            "id": row.id,
            "category_id": row.category_id,
            "name": row.name,
            "description": row.description,
            "price": int(row.price),
            "estimated_hours": int(row.estimated_hours),
        }
    }


# ---------------------------------------------------------------- orders
def random_order_no() -> str:
    stamp = datetime.now(APP_TZ).strftime("%Y%m%d")
    tail = "".join(secrets.choice(string.ascii_uppercase + string.digits) for _ in range(8))
    return f"PMS-{stamp}-{tail}"


@app.get("/api/v1/orders")
def list_orders(
    status: str | None = None,
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    stmt = select(Order).where(Order.user_id == user.id).order_by(Order.id.desc()).limit(20)
    if status:
        stmt = stmt.where(Order.status == status)
    rows = db.scalars(stmt).all()
    return {"data": [order_out(db, row) for row in rows]}


@app.post("/api/v1/orders", status_code=201)
async def create_order(
    package_id: int = Form(...),
    uid: str = Form(...),
    server: str = Form(...),
    game_username: str | None = Form(None),
    game_password: str | None = Form(None),
    username: str | None = Form(None),
    password: str | None = Form(None),
    notes: str | None = Form(None),
    customer_notes: str | None = Form(None),
    accept_disclaimer: str | None = Form(None),
    attachment: UploadFile | None = File(None),
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    del accept_disclaimer
    account_user = (username or game_username or "").strip()
    account_pass = password or game_password or ""
    note = customer_notes if customer_notes is not None else notes
    if not account_user or not account_pass:
        fail(422, "Username dan password game wajib diisi")
    if server not in SERVER_VALUES:
        fail(422, "Server tidak valid")
    pkg = db.scalar(
        select(JokiPackage).where(
            JokiPackage.id == package_id, JokiPackage.is_active.is_(True)
        )
    )
    if pkg is None:
        fail(422, "Paket tidak tersedia")

    attachment_url = await save_upload(attachment, "orders/attachments") if attachment else None
    for _ in range(5):
        order = Order(
            order_no=random_order_no(),
            user_id=user.id,
            package_id=pkg.id,
            status="pending_payment",
            price_snapshot=pkg.price,
            total_amount=pkg.price,
            est_hours_snapshot=pkg.estimated_hours,
            queue_priority=0,
            customer_notes=note,
        )
        db.add(order)
        try:
            db.flush()
            db.add(
                OrderGameAccount(
                    order_id=order.id,
                    uid=uid.strip(),
                    server=server,
                    credential_encrypted=encrypt_credential(account_user, account_pass),
                    attachment_url=attachment_url,
                )
            )
            db.commit()
            db.refresh(order)
            return {"data": order_out(db, order)}
        except IntegrityError:
            db.rollback()
    fail(500, "Gagal membuat nomor pesanan. Coba lagi.")


@app.get("/api/v1/orders/{order_no}")
def show_order(
    order_no: str, user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    order = db.scalar(
        select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
    )
    if order is None:
        fail(404, "Pesanan tidak ditemukan")
    return {"data": order_out(db, order)}


@app.get("/api/v1/orders/{order_no}/queue")
def order_queue(
    order_no: str, user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    order = db.scalar(
        select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
    )
    if order is None:
        fail(404, "Pesanan tidak ditemukan")
    position = queue_position(db, order)
    ahead = (position - 1) if position else 0
    active = int(
        db.scalar(
            select(func.count())
            .select_from(User)
            .where(User.role == "booster", User.status == "active")
        )
        or 0
    )
    estimate = None
    if position is not None and active > 0:
        estimate = math.ceil(ahead * int(order.est_hours_snapshot) / active)
    return {
        "data": {
            "status": order.status,
            "position": position,
            "orders_ahead": ahead,
            "active_boosters": active,
            "estimate_hours": estimate,
        }
    }


# ---------------------------------------------------------------- payments
@app.get("/api/v1/payments/manual-info")
def manual_info(_: User = Depends(current_user)) -> dict:
    return {
        "data": {
            "bank_name": config.MANUAL_BANK_NAME,
            "account_number": config.MANUAL_ACCOUNT_NUMBER,
            "account_name": config.MANUAL_ACCOUNT_NAME,
        }
    }


@app.post("/api/v1/orders/{order_no}/payments/manual", status_code=201)
async def upload_manual(
    order_no: str,
    proof: UploadFile = File(...),
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    order = db.scalar(
        select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
    )
    if order is None:
        fail(404, "Pesanan tidak ditemukan")
    if order.status != "pending_payment":
        fail(422, "Pesanan tidak menunggu pembayaran")
    if db.scalar(
        select(Payment).where(
            Payment.order_id == order.id,
            Payment.method == "manual",
            Payment.status == "pending",
        )
    ):
        fail(422, "Bukti transfer sudah menunggu verifikasi")

    url = await save_upload(proof, "payments/proofs")
    try:
        with SessionLocal() as tx:
            with tx.begin():
                locked = tx.execute(
                    select(Order).where(Order.id == order.id).with_for_update()
                ).scalar_one()
                if locked.status != "pending_payment":
                    fail(422, "Pesanan tidak menunggu pembayaran")
                exists = tx.scalar(
                    select(Payment).where(
                        Payment.order_id == locked.id,
                        Payment.method == "manual",
                        Payment.status == "pending",
                    )
                )
                if exists:
                    fail(422, "Bukti transfer sudah menunggu verifikasi")
                ref = f"MANUAL-{locked.order_no}-{datetime.now(APP_TZ):%Y%m%d%H%M%S}-{secrets.token_hex(2).upper()}"
                tx.add(
                    Payment(
                        order_id=locked.id,
                        method="manual",
                        gateway_ref=ref,
                        amount=locked.total_amount,
                        status="pending",
                        proof_url=url,
                    )
                )
        return {"data": {"status": "pending"}}
    except Exception:
        path = config.STORAGE_DIR / url.split("/storage/", 1)[-1]
        path.unlink(missing_ok=True)
        raise


@app.post("/api/v1/orders/{order_no}/payments/gateway", status_code=201)
def create_gateway(
    order_no: str, user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    order = db.scalar(
        select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
    )
    if order is None:
        fail(404, "Pesanan tidak ditemukan")
    if order.status != "pending_payment":
        fail(422, "Pesanan tidak menunggu pembayaran")
    if not config.MIDTRANS_SERVER_KEY or not config.MIDTRANS_CLIENT_KEY:
        fail(422, "Pembayaran online belum dikonfigurasi")

    with SessionLocal() as tx:
        with tx.begin():
            locked = tx.execute(
                select(Order).where(Order.id == order.id).with_for_update()
            ).scalar_one()
            payment = tx.scalar(
                select(Payment)
                .where(
                    Payment.order_id == locked.id,
                    Payment.method == "gateway",
                    Payment.status == "pending",
                )
                .order_by(Payment.id.desc())
                .limit(1)
            )
            if payment is None:
                payment = Payment(
                    order_id=locked.id,
                    method="gateway",
                    gateway_ref=locked.order_no,
                    amount=locked.total_amount,
                    status="pending",
                )
                tx.add(payment)
                tx.flush()
        payment_id = payment.id

    base = "https://app.midtrans.com" if config.MIDTRANS_PRODUCTION else "https://app.sandbox.midtrans.com"
    payload = {
        "transaction_details": {
            "order_id": order.order_no,
            "gross_amount": int(order.total_amount),
        },
        "customer_details": {"first_name": user.name, "email": user.email},
        "callbacks": {"finish": f"{config.PUBLIC_URL}/payment/finish"},
    }
    try:
        with httpx.Client(timeout=20) as client:
            response = client.post(
                f"{base}/snap/v1/transactions",
                auth=(config.MIDTRANS_SERVER_KEY, ""),
                json=payload,
            )
        body = response.json()
    except (httpx.HTTPError, ValueError):
        fail(422, "Gagal membuat transaksi pembayaran. Coba lagi.")
    if response.status_code >= 300 or not body.get("token"):
        fail(422, "Gagal membuat transaksi pembayaran. Coba lagi.")

    with SessionLocal() as tx:
        payment = tx.get(Payment, payment_id)
        if payment is None:
            fail(404, "Pembayaran tidak ditemukan")
        return {
            "data": {
                "method": payment.method,
                "status": payment.status,
                "snap_token": body["token"],
                "redirect_url": body.get("redirect_url"),
                "client_key": config.MIDTRANS_CLIENT_KEY,
            }
        }


@app.get("/api/v1/orders/{order_no}/payment")
def payment_status(
    order_no: str, user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    order = db.scalar(
        select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
    )
    if order is None:
        fail(404, "Pesanan tidak ditemukan")
    payment = latest_payment(db, order.id)
    return {
        "data": {
            "status": payment.status if payment else "pending",
            "order_status": order.status,
            "method": payment.method if payment else None,
            "paid_at": iso(payment.paid_at) if payment else None,
        }
    }


@app.post("/api/v1/payments/midtrans/webhook")
def midtrans_webhook(payload: dict, db: Session = Depends(get_db)) -> dict:
    if not config.MIDTRANS_SERVER_KEY:
        fail(403, "Signature tidak valid")
    try:
        raw = (
            str(payload["order_id"])
            + str(payload["status_code"])
            + str(payload["gross_amount"])
            + config.MIDTRANS_SERVER_KEY
        )
    except KeyError:
        fail(422, "Payload tidak lengkap")
    expected = hashlib.sha512(raw.encode()).hexdigest()
    if not hmac.compare_digest(expected, str(payload.get("signature_key", ""))):
        fail(403, "Signature tidak valid")

    order = db.scalar(select(Order).where(Order.order_no == payload["order_id"]))
    if order is None:
        fail(404, "Order tidak ditemukan")
    try:
        gross = Decimal(str(payload["gross_amount"]))
    except (KeyError, InvalidOperation):
        fail(422, "Nominal tidak valid")
    if gross != Decimal(int(order.total_amount or 0)):
        fail(422, "Nominal tidak sesuai")
    payment = None
    if payload.get("transaction_id"):
        payment = db.scalar(
            select(Payment)
            .where(Payment.order_id == order.id, Payment.gateway_ref == payload["transaction_id"])
            .order_by(Payment.id.desc())
            .limit(1)
        )
    if payment is None:
        payment = db.scalar(
            select(Payment)
            .where(Payment.order_id == order.id, Payment.gateway_ref == order.order_no)
            .order_by(Payment.id.desc())
            .limit(1)
        )
    if payment is None:
        payment = latest_payment(db, order.id)
    if payment is None:
        fail(404, "Pembayaran tidak ditemukan")
    if payment.status in {"paid", "failed", "refunded"}:
        return {"message": "Pembayaran sudah diproses sebelumnya", "changed": False}

    fraud = payload.get("fraud_status")
    transaction_status = payload.get("transaction_status")
    if fraud == "deny" or transaction_status in {"deny", "cancel", "failure", "expire"}:
        target = "failed"
    elif transaction_status in {"settlement", "capture"}:
        target = "paid"
    else:
        return {"message": "Menunggu pembayaran", "changed": False}

    payment.status = target
    if target == "paid":
        payment.paid_at = now_aware()
    if order.status == "pending_payment":
        if target == "paid":
            order.status = "queued"
            order.paid_at = now_aware()
        else:
            order.status = "cancelled"
            order.cancel_reason = f"Pembayaran gagal ({transaction_status})"
    if target == "paid":
        notify_user(
            db,
            order.user_id,
            "Pembayaran diterima",
            f"Pesanan #{order.order_no} sudah masuk antrean.",
            order.order_no,
        )
    db.commit()
    return {"message": "OK", "changed": True}


# ---------------------------------------------------------------- invoice
@app.get("/api/v1/orders/{order_no}/invoice-link")
def invoice_link(
    order_no: str, user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    order = db.scalar(
        select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
    )
    if order is None:
        fail(404, "Pesanan tidak ditemukan")
    if not order_is_paid(db, order):
        fail(422, "Invoice hanya tersedia setelah pembayaran berhasil.")
    expires = int(time.time()) + 900
    signature = invoice_signature(order.order_no, expires)
    return {
        "data": {
            "url": (
                f"{config.PUBLIC_URL}/invoices/{quote(order.order_no)}"
                f"?expires={expires}&signature={signature}"
            )
        }
    }


@app.get("/invoices/{order_no}")
def invoice_pdf(
    order_no: str, expires: int, signature: str, db: Session = Depends(get_db)
) -> Response:
    if expires < int(time.time()) or not hmac.compare_digest(
        invoice_signature(order_no, expires), signature
    ):
        fail(403, "Tautan invoice kedaluwarsa")
    order = db.scalar(
        select(Order)
        .options(joinedload(Order.user), joinedload(Order.package))
        .where(Order.order_no == order_no)
    )
    if order is None or not order_is_paid(db, order):
        fail(404, "Invoice tidak ditemukan")
    payment = latest_payment(db, order.id)
    lines = [
        "INVOICE",
        "Paiminstore",
        "",
        f"Nomor pesanan: {order.order_no}",
        f"Tanggal bayar: {iso(order.paid_at) or '-'}",
        f"Nama pelanggan: {order.user.name}",
        f"Email: {order.user.email}",
        f"Paket: {order.package.name}",
        f"Metode: {payment.method if payment else '-'}",
        f"Total: Rp {int(order.total_amount):,}".replace(",", "."),
    ]
    return Response(
        content=pdf_bytes(lines),
        media_type="application/pdf",
        headers={"Content-Disposition": f'inline; filename="invoice-{order.order_no}.pdf"'},
    )


# ---------------------------------------------------------------- chat
@app.get("/api/v1/chat/messages")
def chat_messages(
    after_id: int | None = None,
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    conversation = db.scalar(select(Conversation).where(Conversation.user_id == user.id))
    if conversation is None:
        return {"data": []}
    stmt = (
        select(Message)
        .options(joinedload(Message.conversation), joinedload(Message.order))
        .where(Message.conversation_id == conversation.id)
    )
    if after_id is not None:
        stmt = stmt.where(Message.id > after_id).order_by(Message.id)
        rows = db.scalars(stmt).all()
    else:
        stmt = stmt.order_by(Message.id.desc()).limit(50)
        rows = list(reversed(db.scalars(stmt).all()))
    return {"data": [message_out(row) for row in rows]}


@app.post("/api/v1/chat/messages", status_code=201)
async def send_message(
    body: str | None = Form(None),
    order_no: str | None = Form(None),
    attachment: UploadFile | None = File(None),
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    text = (body or "").strip()
    if len(text) > 2000:
        fail(422, "Pesan maksimal 2000 karakter")
    if not text and attachment is None:
        fail(422, "Pesan tidak boleh kosong")
    order = None
    if order_no:
        order = db.scalar(
            select(Order).where(Order.order_no == order_no, Order.user_id == user.id)
        )
        if order is None:
            fail(422, "Pesanan tidak ditemukan")
    url = await save_upload(attachment, "chat") if attachment else None
    try:
        with SessionLocal() as tx:
            with tx.begin():
                conversation = tx.scalar(
                    select(Conversation)
                    .where(Conversation.user_id == user.id)
                    .with_for_update()
                )
                if conversation is None:
                    conversation = Conversation(user_id=user.id, admin_unread=0, user_unread=0)
                    tx.add(conversation)
                    tx.flush()
                message = Message(
                    conversation_id=conversation.id,
                    sender_id=user.id,
                    order_id=order.id if order else None,
                    body=text,
                    attachment_url=url,
                )
                tx.add(message)
                conversation.admin_unread = int(conversation.admin_unread or 0) + 1
                conversation.last_message_at = now_aware()
                tx.flush()
                tx.refresh(message)
        with SessionLocal() as fresh:
            row = fresh.scalar(
                select(Message)
                .options(joinedload(Message.conversation), joinedload(Message.order))
                .where(Message.id == message.id)
            )
            return {"data": message_out(row)}
    except Exception:
        if url:
            path = config.STORAGE_DIR / url.split("/storage/", 1)[-1]
            path.unlink(missing_ok=True)
        raise


@app.post("/api/v1/chat/read")
def chat_read(user: User = Depends(current_user), db: Session = Depends(get_db)) -> dict:
    with SessionLocal() as tx:
        with tx.begin():
            conversation = tx.scalar(
                select(Conversation)
                .where(Conversation.user_id == user.id)
                .with_for_update()
            )
            if conversation is not None:
                tx.query(Message).filter(
                    Message.conversation_id == conversation.id,
                    Message.sender_id != user.id,
                    Message.read_at.is_(None),
                ).update({"read_at": now_aware()}, synchronize_session=False)
                conversation.user_unread = 0
    return {"data": {"status": "ok"}}


@app.get("/api/v1/chat/unread-count")
def chat_unread(user: User = Depends(current_user), db: Session = Depends(get_db)) -> dict:
    conversation = db.scalar(select(Conversation).where(Conversation.user_id == user.id))
    return {"data": {"count": int(conversation.user_unread) if conversation else 0}}


# ---------------------------------------------------------------- notifications
@app.get("/api/v1/notifications")
def notifications(
    user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    rows = db.scalars(
        select(Notification)
        .where(
            Notification.notifiable_type == USER_TYPE,
            Notification.notifiable_id == user.id,
        )
        .order_by(Notification.created_at.desc())
        .limit(50)
    ).all()
    return {"data": [notification_out(row) for row in rows]}


@app.post("/api/v1/notifications/{notification_id}/read")
def notification_read(
    notification_id: str,
    user: User = Depends(current_user),
    db: Session = Depends(get_db),
) -> dict:
    row = db.scalar(
        select(Notification).where(
            Notification.id == notification_id,
            Notification.notifiable_type == USER_TYPE,
            Notification.notifiable_id == user.id,
        )
    )
    if row is None:
        fail(404, "Notifikasi tidak ditemukan")
    row.read_at = utcnow_naive()
    db.commit()
    return {"data": {"status": "ok"}}


@app.post("/api/v1/notifications/read-all")
def notifications_read_all(
    user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    db.query(Notification).filter(
        Notification.notifiable_type == USER_TYPE,
        Notification.notifiable_id == user.id,
        Notification.read_at.is_(None),
    ).update({"read_at": utcnow_naive()}, synchronize_session=False)
    db.commit()
    return {"data": {"status": "ok"}}


@app.get("/api/v1/notifications/unread-count")
def notifications_unread(
    user: User = Depends(current_user), db: Session = Depends(get_db)
) -> dict:
    count = db.scalar(
        select(func.count())
        .select_from(Notification)
        .where(
            Notification.notifiable_type == USER_TYPE,
            Notification.notifiable_id == user.id,
            Notification.read_at.is_(None),
        )
    )
    return {"data": {"count": int(count or 0)}}
