import os
import shutil
from pathlib import Path

os.environ.setdefault(
    "DATABASE_URL", "postgresql+psycopg://postgres:secret@127.0.0.1:5440/paimin_test"
)
os.environ.setdefault("JWT_SECRET", "test-secret-0123456789abcdef-0123456789")
os.environ.setdefault("CREDENTIAL_KEY", "base64:" + "A" * 43 + "=")
os.environ.setdefault("PUBLIC_URL", "http://testserver")
os.environ.setdefault("STORAGE_DIR", "/tmp/paimin-fastapi-storage")
os.environ.setdefault("MANUAL_BANK_NAME", "BCA")
os.environ.setdefault("MANUAL_ACCOUNT_NUMBER", "1234567890")
os.environ.setdefault("MANUAL_ACCOUNT_NAME", "Paiminstore")
os.environ.setdefault("MIDTRANS_SERVER_KEY", "test-server-key")
os.environ.setdefault("MIDTRANS_CLIENT_KEY", "test-client-key")

import pytest
from fastapi.testclient import TestClient

from app.db import Base, engine
from app.main import app


@pytest.fixture(autouse=True)
def reset_db():
    Base.metadata.drop_all(engine)
    Base.metadata.create_all(engine)
    storage = Path(os.environ["STORAGE_DIR"])
    shutil.rmtree(storage, ignore_errors=True)
    storage.mkdir(parents=True, exist_ok=True)
    yield


@pytest.fixture
def client():
    with TestClient(app) as test_client:
        yield test_client
