"""Asynchronous multi-view virtual try-on job manager and inference pipeline."""

from __future__ import annotations

import logging
import threading
import time
import uuid
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass, field
from typing import Dict, Optional

import cv2
import numpy as np

from catalogue import ALL_ACCESSORIES, check_compatibility
from config import settings
from image_processing import (
    compute_multiview_consistency_score,
    encode_png_base64,
    render_accessory_tryon,
    render_garment_tryon,
)
from validation import decode_base64_image, validate_product_garment_image

logger = logging.getLogger("virtual_tryon.tryon")

_EXECUTOR = ThreadPoolExecutor(max_workers=2)
_LOCK = threading.Lock()


@dataclass
class CustomerSession:
    token: str
    model_category: str
    view_paths: Dict[str, str]
    expires_at: float


@dataclass
class TryonJobState:
    job_id: str
    status: str = "PENDING"
    progress_percent: int = 0
    error_code: Optional[str] = None
    message: str = "Queued"
    result_path: Optional[str] = None
    provider_used: Optional[str] = None
    multi_view_limitation_note: Optional[str] = None
    expires_at: float = field(default_factory=lambda: time.time() + 86400)


_SESSIONS: Dict[str, CustomerSession] = {}
_JOBS: Dict[str, TryonJobState] = {}


def cleanup_expired() -> None:
    """Delete expired temporary customer photographs and job results per retention policy."""
    now = time.time()
    with _LOCK:
        expired_sessions = [k for k, v in _SESSIONS.items() if v.expires_at < now]
        for k in expired_sessions:
            sess = _SESSIONS.pop(k, None)
            if sess:
                for p in sess.view_paths.values():
                    try:
                        import os
                        if os.path.exists(p):
                            os.remove(p)
                    except OSError:
                        pass

        expired_jobs = [k for k, v in _JOBS.items() if v.expires_at < now]
        for k in expired_jobs:
            job = _JOBS.pop(k, None)
            if job and job.result_path:
                try:
                    import os
                    if os.path.exists(job.result_path):
                        os.remove(job.result_path)
                except OSError:
                    pass


def register_customer_session(
    model_category: str,
    decoded_views: Dict[str, np.ndarray],
    retention_hours: int,
) -> str:
    """Persist validated customer views privately in temp storage and return session token."""
    cleanup_expired()
    token = uuid.uuid4().hex
    session_dir = settings.temp_dir / "sessions" / token
    session_dir.mkdir(parents=True, exist_ok=True)

    view_paths: Dict[str, str] = {}
    for view_name, bgr in decoded_views.items():
        path = session_dir / f"{view_name}.png"
        cv2.imwrite(str(path), bgr)
        view_paths[view_name] = str(path)

    with _LOCK:
        _SESSIONS[token] = CustomerSession(
            token=token,
            model_category=model_category,
            view_paths=view_paths,
            expires_at=time.time() + max(1, retention_hours) * 3600,
        )
    return token


def start_tryon_job(
    product_id: int,
    sku: str,
    classification: str,
    garment_category: str,
    model_category: str,
    selected_size: Optional[str],
    session_token: str,
    product_views_b64: Dict[str, str],
    other_highlight_note: Optional[str] = None,
) -> TryonJobState:
    """Validate compatibility and inputs, then dispatch async try-on job."""
    decision = check_compatibility(model_category, classification, garment_category)
    if not decision.compatible:
        return TryonJobState(
            job_id="",
            status="FAILED",
            progress_percent=0,
            error_code=decision.error_code,
            message=decision.message,
        )

    with _LOCK:
        session = _SESSIONS.get(session_token)
    if not session or session.expires_at < time.time():
        return TryonJobState(
            job_id="",
            status="FAILED",
            progress_percent=0,
            error_code="INVALID_IMAGE",
            message="Customer photograph session expired or not found. Please re-upload photographs.",
        )

    required_views = ["FRONT", "BACK", "SIDE_1", "SIDE_2"]
    decoded_product_views: Dict[str, np.ndarray] = {}
    for v in required_views:
        b64 = product_views_b64.get(v)
        if not b64:
            return TryonJobState(
                job_id="",
                status="FAILED",
                progress_percent=0,
                error_code="PRODUCT_VIEW_IMAGES_MISSING",
                message="All four product views are required for virtual try-on.",
            )
        bgr, err = decode_base64_image(b64, settings.max_image_mb * 1024 * 1024)
        if err or bgr is None:
            return TryonJobState(
                job_id="",
                status="FAILED",
                progress_percent=0,
                error_code="PRODUCT_VIEW_IMAGE_INVALID",
                message=err.message if err else "Invalid product view image.",
            )
        garment_check = validate_product_garment_image(bgr, enable_folded_detection=True)
        if not garment_check.valid:
            return TryonJobState(
                job_id="",
                status="FAILED",
                progress_percent=0,
                error_code=garment_check.error_code,
                message=garment_check.message,
            )
        decoded_product_views[v] = bgr

    # Validate optional OTHER detail view (e.g. shirt collar / saree pallu) if provided
    if product_views_b64.get("OTHER"):
        other_bgr, err = decode_base64_image(
            product_views_b64["OTHER"], settings.max_image_mb * 1024 * 1024
        )
        if not err and other_bgr is not None:
            decoded_product_views["OTHER"] = other_bgr
    if other_highlight_note:
        logger.info("Product %s highlighted detail: %s", sku, other_highlight_note)

    job_id = uuid.uuid4().hex
    job = TryonJobState(
        job_id=job_id,
        status="PENDING",
        progress_percent=10,
        message="Virtual try-on job queued.",
        expires_at=time.time() + settings.retention_hours * 3600,
    )
    with _LOCK:
        _JOBS[job_id] = job

    _EXECUTOR.submit(
        _run_job,
        job_id,
        session,
        decoded_product_views,
        garment_category.lower(),
    )
    return job


def _run_job(
    job_id: str,
    session: CustomerSession,
    product_views: Dict[str, np.ndarray],
    garment_category: str,
) -> None:
    try:
        with _LOCK:
            job = _JOBS[job_id]
            job.status = "PROCESSING"
            job.progress_percent = 35
            job.message = "Running human pose estimation and multi-view consistency checks."

        customer_views: Dict[str, np.ndarray] = {}
        for v, path in session.view_paths.items():
            img = cv2.imread(path)
            if img is not None:
                customer_views[v] = img

        if "FRONT" not in customer_views:
            raise ValueError("Customer FRONT view is missing.")

        consistency = compute_multiview_consistency_score(customer_views, product_views)
        logger.info("Job %s multi-view consistency score=%.2f", job_id, consistency)

        with _LOCK:
            job = _JOBS[job_id]
            job.progress_percent = 70
            job.message = "Synthesizing virtual try-on result."

        if garment_category in ALL_ACCESSORIES:
            rendered = render_accessory_tryon(
                customer_views["FRONT"], product_views["FRONT"], garment_category
            )
            provider = "VTO_cv_accessory_placement"
            limitation = (
                "Accessory placement uses landmark-aware computer vision on the FRONT view; "
                "BACK/SIDE_1/SIDE_2 views were validated for subject consistency."
            )
        else:
            rendered = render_garment_tryon(
                customer_views["FRONT"], product_views["FRONT"], garment_category
            )
            provider = "VTO_cv_pose_garment_transfer"
            limitation = (
                "CPU-only environment: primary try-on synthesis renders on the FRONT view using "
                "pose-aligned garment transfer. All 4 customer and 4 product views are validated "
                "and checked for cross-view consistency; full 3D/multi-view diffusion requires GPU VTON weights."
            )

        out_dir = settings.temp_dir / "results"
        out_dir.mkdir(parents=True, exist_ok=True)
        out_path = out_dir / f"{job_id}.png"
        cv2.imwrite(str(out_path), rendered)

        with _LOCK:
            job = _JOBS[job_id]
            job.status = "COMPLETED"
            job.progress_percent = 100
            job.message = "Virtual try-on completed."
            job.result_path = str(out_path)
            job.provider_used = provider
            job.multi_view_limitation_note = limitation
    except Exception as exc:
        logger.exception("Try-on job %s failed", job_id)
        with _LOCK:
            job = _JOBS[job_id]
            job.status = "FAILED"
            job.error_code = "TRYON_FAILED"
            job.message = f"Virtual try-on processing failed: {exc}"


def get_job(job_id: str) -> Optional[TryonJobState]:
    with _LOCK:
        return _JOBS.get(job_id)


def get_job_result_base64(job_id: str) -> Optional[str]:
    job = get_job(job_id)
    if not job or job.status != "COMPLETED" or not job.result_path:
        return None
    img = cv2.imread(job.result_path)
    if img is None:
        return None
    return encode_png_base64(img)
