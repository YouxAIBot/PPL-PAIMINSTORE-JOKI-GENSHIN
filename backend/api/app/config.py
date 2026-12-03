"""Environment for the FastAPI mobile API.

The Laravel app owns the schema and the admin panel. This service only reads and
writes the same PostgreSQL tables, so every key below must match Laravel's env.
"""

from __future__ import annotations

import os
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]  # backend/


def _env(name: str, default: str = "") -> str:
    return os.getenv(name, default).strip()


DATABASE_URL = _env(
    "DATABASE_URL",
    "postgresql+psycopg://postgres:secret@127.0.0.1:5432/beckend",
)

JWT_SECRET = _env("JWT_SECRET", "dev-only-change-me")
JWT_TTL_DAYS = int(_env("JWT_TTL_DAYS", "30"))

PUBLIC_URL = _env("PUBLIC_URL", "http://127.0.0.1:8000").rstrip("/")
STORAGE_DIR = Path(_env("STORAGE_DIR", str(ROOT / "src" / "storage" / "app" / "public")))

CREDENTIAL_KEY = _env("CREDENTIAL_KEY", "")
MIDTRANS_SERVER_KEY = _env("MIDTRANS_SERVER_KEY", "")
MIDTRANS_CLIENT_KEY = _env("MIDTRANS_CLIENT_KEY", "")
MIDTRANS_PRODUCTION = _env("MIDTRANS_IS_PRODUCTION", "false").lower() in {"1", "true", "yes"}

MANUAL_BANK_NAME = _env("MANUAL_BANK_NAME", "")
MANUAL_ACCOUNT_NUMBER = _env("MANUAL_ACCOUNT_NUMBER", "")
MANUAL_ACCOUNT_NAME = _env("MANUAL_ACCOUNT_NAME", "")

INVOICE_SECRET = _env("INVOICE_SECRET", JWT_SECRET)
APP_TIMEZONE = _env("APP_TIMEZONE", "Asia/Jakarta")
