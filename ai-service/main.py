"""Virtual Try-On Python FastAPI AI Service."""

from __future__ import annotations

import logging
from typing import Any, Dict, List, Optional

from fastapi import Depends, FastAPI, Header, HTTPException, status
from pydantic import BaseModel, Field

from catalogue import check_compatibility
from config import settings
from recommendations import rank_recommendations
from size_recommendation import recommend_size
from tryon import get_job, get_job_result_base64, register_customer_session, start_tryon_job
from validation import (
    decode_base64_image,
    validate_customer_photo,
    validate_product_garment_image,
)

logging.basicConfig(level=getattr(logging, settings.log_level.upper(), logging.INFO))
logger = logging.getLogger("virtual_tryon.api")

app = FastAPI(
    title="Virtual Try-On AI Service",
    description="Internal AI image validation, compatibility, size, recommendation, and virtual try-on service for Magento 2.",
    version="1.0.0",
)


def verify_bearer_token(authorization: Optional[str] = Header(default=None)) -> None:
    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Missing or invalid Bearer token.",
        )
    token = authorization.split(" ", 1)[1].strip()
    if token != settings.api_token:
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="Invalid service authentication token.",
        )


class ProductViewItem(BaseModel):
    view_type: str
    image_base64: str


class ValidateProductViewsRequest(BaseModel):
    product_id: int
    sku: str
    garment_category: Optional[str] = None
    enable_folded_detection: bool = True
    views: List[ProductViewItem]


class CustomerImagesRequest(BaseModel):
    model_category: str
    retention_hours: int = 24
    max_image_size_mb: int = 10
    enable_view_mismatch_detection: bool = True
    views: Dict[str, str]


class SizeRecommendRequest(BaseModel):
    product_id: int
    sku: Optional[str] = None
    garment_category: Optional[str] = None
    classification: Optional[str] = None
    size_chart: Optional[Dict[str, Any]] = None
    enable_fallback: bool = True
    measurements: Dict[str, Optional[float]] = Field(default_factory=dict)


class RecommendationsRequest(BaseModel):
    model_category: str
    occasion: Optional[str] = None
    theme: Optional[str] = None
    color_preference: Optional[str] = None
    style_preference: Optional[str] = None
    size_preference: Optional[str] = None
    product_category: Optional[str] = None
    session_token: Optional[str] = None
    catalogue: List[Dict[str, Any]] = Field(default_factory=list)


class TryonRequest(BaseModel):
    product_id: int
    sku: str
    product_name: Optional[str] = None
    classification: str
    garment_category: str
    model_category: str
    selected_size: Optional[str] = None
    session_token: str
    product_views: Dict[str, str]
    other_highlight_note: Optional[str] = None


@app.get("/health")
def health() -> Dict[str, str]:
    return {"status": "ok", "service": "Virtual Try-On AI Service"}


@app.post("/internal/validate-product-views", dependencies=[Depends(verify_bearer_token)])
def validate_product_views(req: ValidateProductViewsRequest) -> Dict[str, Any]:
    results: Dict[str, Dict[str, Any]] = {}
    max_bytes = settings.max_image_mb * 1024 * 1024

    for item in req.views:
        bgr, err = decode_base64_image(item.image_base64, max_bytes=max_bytes)
        if err or bgr is None:
            results[item.view_type] = {
                "valid": False,
                "error_code": err.error_code if err else "INVALID_IMAGE",
                "message": err.message if err else "Invalid image.",
            }
            continue

        outcome = validate_product_garment_image(
            bgr, enable_folded_detection=req.enable_folded_detection
        )
        results[item.view_type] = {
            "valid": outcome.valid,
            "error_code": outcome.error_code,
            "message": outcome.message,
        }

    return {"success": True, "results": results}


@app.post("/internal/customer-images", dependencies=[Depends(verify_bearer_token)])
def upload_customer_images(req: CustomerImagesRequest) -> Dict[str, Any]:
    required_views = ["FRONT", "BACK", "SIDE_1", "SIDE_2"]
    max_bytes = min(req.max_image_size_mb, settings.max_image_mb) * 1024 * 1024
    decoded_views = {}

    for view_name in required_views:
        raw_b64 = req.views.get(view_name, "")
        bgr, err = decode_base64_image(raw_b64, max_bytes=max_bytes)
        if err or bgr is None:
            return {
                "success": False,
                "error_code": err.error_code if err else "INVALID_IMAGE",
                "message": f"{view_name}: {err.message if err else 'Invalid image.'}",
            }

        outcome = validate_customer_photo(
            bgr,
            expected_view=view_name,
            check_view_mismatch=req.enable_view_mismatch_detection,
        )
        if not outcome.valid:
            return {
                "success": False,
                "error_code": outcome.error_code,
                "message": outcome.message,
            }
        decoded_views[view_name] = bgr

    token = register_customer_session(
        model_category=req.model_category.upper(),
        decoded_views=decoded_views,
        retention_hours=req.retention_hours,
    )
    return {
        "success": True,
        "session_token": token,
        "validated_views": required_views,
        "message": "All 4 customer photographs validated and stored temporarily.",
    }


@app.post("/internal/size/recommend", dependencies=[Depends(verify_bearer_token)])
def api_recommend_size(req: SizeRecommendRequest) -> Dict[str, Any]:
    advice = recommend_size(
        measurements=req.measurements,
        product_size_chart=req.size_chart,
        enable_fallback=req.enable_fallback,
    )
    return {
        "success": advice.success,
        "recommended_size": advice.recommended_size,
        "reason": advice.reason,
        "is_estimate": advice.is_estimate,
        "confidence": advice.confidence,
        "measurement_comparison": advice.measurement_comparison,
        "error_code": advice.error_code,
        "message": advice.reason,
    }


@app.post("/internal/recommendations", dependencies=[Depends(verify_bearer_token)])
def api_recommendations(req: RecommendationsRequest) -> Dict[str, Any]:
    ranked = rank_recommendations(
        model_category=req.model_category,
        catalogue=req.catalogue,
        occasion=req.occasion,
        theme=req.theme,
        color_preference=req.color_preference,
        style_preference=req.style_preference,
        size_preference=req.size_preference,
        product_category=req.product_category,
    )
    return {"success": True, "recommendations": ranked}


@app.post("/internal/tryon", dependencies=[Depends(verify_bearer_token)])
def api_start_tryon(req: TryonRequest) -> Dict[str, Any]:
    decision = check_compatibility(
        req.model_category, req.classification, req.garment_category
    )
    if not decision.compatible:
        return {
            "success": False,
            "status": "FAILED",
            "error_code": decision.error_code,
            "message": decision.message,
        }

    job = start_tryon_job(
        product_id=req.product_id,
        sku=req.sku,
        classification=req.classification,
        garment_category=req.garment_category,
        model_category=req.model_category,
        selected_size=req.selected_size,
        session_token=req.session_token,
        product_views_b64=req.product_views,
        other_highlight_note=req.other_highlight_note,
    )

    return {
        "success": job.status != "FAILED",
        "job_id": job.job_id or None,
        "status": job.status,
        "progress_percent": job.progress_percent,
        "error_code": job.error_code,
        "message": job.message,
    }


@app.get("/internal/jobs/{job_id}", dependencies=[Depends(verify_bearer_token)])
def api_job_status(job_id: str) -> Dict[str, Any]:
    job = get_job(job_id)
    if not job:
        return {
            "success": False,
            "status": "FAILED",
            "error_code": "TRYON_FAILED",
            "message": "Try-on job not found or expired.",
        }
    return {
        "success": job.status != "FAILED",
        "job_id": job.job_id,
        "status": job.status,
        "progress_percent": job.progress_percent,
        "error_code": job.error_code,
        "message": job.message,
    }


@app.get("/internal/jobs/{job_id}/result", dependencies=[Depends(verify_bearer_token)])
def api_job_result(job_id: str) -> Dict[str, Any]:
    job = get_job(job_id)
    if not job:
        return {
            "success": False,
            "status": "FAILED",
            "error_code": "TRYON_FAILED",
            "message": "Try-on job not found or expired.",
        }
    if job.status != "COMPLETED":
        return {
            "success": False,
            "status": job.status,
            "error_code": job.error_code or "TRYON_FAILED",
            "message": job.message,
        }
    b64 = get_job_result_base64(job_id)
    return {
        "success": b64 is not None,
        "job_id": job.job_id,
        "status": job.status,
        "result_image_base64": b64,
        "provider_used": job.provider_used,
        "multi_view_limitation_note": job.multi_view_limitation_note,
        "message": "Virtual try-on result retrieved.",
    }
