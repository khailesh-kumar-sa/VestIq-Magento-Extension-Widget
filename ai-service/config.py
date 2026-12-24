"""Configuration for the Virtual Try-On Python AI service."""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path
from dotenv import load_dotenv

load_dotenv()


@dataclass(frozen=True)
class Settings:
    api_token: str = os.getenv("VTO_API_TOKEN", "dev-vto-token")
    temp_dir: Path = Path(os.getenv("VTO_TEMP_DIR", "./tmp_VTO_storage")).resolve()
    retention_hours: int = int(os.getenv("VTO_RETENTION_HOURS", "24"))
    max_image_mb: int = int(os.getenv("VTO_MAX_IMAGE_MB", "10"))
    tryon_provider: str = os.getenv("VTO_TRYON_PROVIDER", "auto")
    log_level: str = os.getenv("VTO_LOG_LEVEL", "INFO")


settings = Settings()
settings.temp_dir.mkdir(parents=True, exist_ok=True)
