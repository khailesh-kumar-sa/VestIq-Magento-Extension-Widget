"""Comprehensive automated tests for Virtual Try-On Python AI Service."""

from __future__ import annotations

import base64
import io
import os
import sys
import time
from pathlib import Path

import cv2
import numpy as np
from fastapi.testclient import TestClient
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from config import settings
from main import app

client = TestClient(app)
AUTH_HEADER = {"Authorization": f"Bearer {settings.api_token}"}


def _img_to_b64(bgr: np.ndarray, fmt: str = "PNG") -> str:
    rgb = cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB)
    pil = Image.fromarray(rgb)
    buf = io.BytesIO()
    pil.save(buf, format=fmt)
    return base64.b64encode(buf.getvalue()).decode("ascii")


def _make_unfolded_shirt_image() -> np.ndarray:
    """Create a synthetic T-shirt silhouette on a clean light background (non-rectangular)."""
    img = np.full((320, 320, 3), 240, dtype=np.uint8)
    # Torso
    cv2.rectangle(img, (110, 80), (210, 260), (40, 80, 180), -1)
    # Left & right sleeves (creates T-shape so extent < 0.80)
    cv2.rectangle(img, (45, 80), (110, 145), (40, 80, 180), -1)
    cv2.rectangle(img, (210, 80), (275, 145), (40, 80, 180), -1)
    return img


def _make_folded_garment_image() -> np.ndarray:
    """Create a synthetic tightly folded rectangular garment on a clean background."""
    img = np.full((320, 320, 3), 240, dtype=np.uint8)
    cv2.rectangle(img, (75, 95), (245, 225), (35, 90, 160), -1)
    return img


def _make_person_silhouette(view: str = "BACK") -> np.ndarray:
    """Create a synthetic person silhouette (no frontal face) for BACK/SIDE views."""
    img = np.full((360, 260, 3), 230, dtype=np.uint8)
    # Head
    cv2.circle(img, (130, 65), 28, (90, 75, 65), -1)
    # Torso & legs
    width = 50 if view == "BACK" else 30
    cv2.rectangle(img, (130 - width, 100), (130 + width, 240), (50, 70, 120), -1)
    cv2.rectangle(img, (130 - width // 2, 240), (130 + width // 2, 330), (30, 30, 50), -1)
    return img


def test_health_and_auth_enforcement() -> None:
    res = client.get("/health")
    assert res.status_code == 200
    assert res.json()["status"] == "ok"

    unauth = client.post("/internal/recommendations", json={"model_category": "MALE", "catalogue": []})
    assert unauth.status_code == 401

    wrong = client.post(
        "/internal/recommendations",
        headers={"Authorization": "Bearer wrong-token"},
        json={"model_category": "MALE", "catalogue": []},
    )
    assert wrong.status_code == 403


def test_folded_vs_unfolded_garment_validation() -> None:
    unfolded_b64 = _img_to_b64(_make_unfolded_shirt_image())
    folded_b64 = _img_to_b64(_make_folded_garment_image())

    res = client.post(
        "/internal/validate-product-views",
        headers=AUTH_HEADER,
        json={
            "product_id": 101,
            "sku": "TSHIRT-01",
            "garment_category": "tshirt",
            "enable_folded_detection": True,
            "views": [
                {"view_type": "FRONT", "image_base64": unfolded_b64},
                {"view_type": "BACK", "image_base64": folded_b64},
            ],
        },
    )
    assert res.status_code == 200
    data = res.json()["results"]
    assert data["FRONT"]["valid"] is True
    assert data["BACK"]["valid"] is False
    assert data["BACK"]["error_code"] == "FOLDED_CLOTHING_IMAGE"


def test_gender_kids_and_accessory_compatibility() -> None:
    from catalogue import check_compatibility

    # Male cannot wear saree or handbag
    d1 = check_compatibility("MALE", "FEMALE_EXCLUSIVE", "saree")
    assert not d1.compatible and d1.error_code == "GENDER_OUTFIT_MISMATCH"
    assert d1.message == "Gender: Outfit Not Matched"

    d2 = check_compatibility("MALE", "UNISEX", "handbag")
    assert not d2.compatible and d2.error_code == "GENDER_OUTFIT_MISMATCH"

    # Female cannot wear dhoti
    d3 = check_compatibility("FEMALE", "MALE_EXCLUSIVE", "dhoti")
    assert not d3.compatible and d3.error_code == "GENDER_OUTFIT_MISMATCH"

    # Female can wear handbag
    assert check_compatibility("FEMALE", "FEMALE_EXCLUSIVE", "handbag").compatible

    # Kids cannot wear adult UNISEX shirt, adults cannot wear KIDS_EXCLUSIVE
    d4 = check_compatibility("KIDS", "UNISEX", "shirt")
    assert not d4.compatible and d4.error_code == "KIDS_ADULT_MISMATCH"

    d5 = check_compatibility("MALE", "KIDS_EXCLUSIVE", "shirt")
    assert not d5.compatible and d5.error_code == "KIDS_ADULT_MISMATCH"

    # Kids can wear KIDS_EXCLUSIVE shirt and unisex sunglasses
    assert check_compatibility("KIDS", "KIDS_EXCLUSIVE", "shirt").compatible
    assert check_compatibility("KIDS", "UNISEX", "sunglasses").compatible

    # Kids handbag only if KIDS_EXCLUSIVE
    assert not check_compatibility("KIDS", "UNISEX", "handbag").compatible
    assert check_compatibility("KIDS", "KIDS_EXCLUSIVE", "handbag").compatible

    # Unsupported category
    d6 = check_compatibility("MALE", "UNISEX", "spacesuit")
    assert not d6.compatible and d6.error_code == "UNSUPPORTED_CATEGORY"


def test_size_recommendation() -> None:
    # Product chart match
    res = client.post(
        "/internal/size/recommend",
        headers=AUTH_HEADER,
        json={
            "product_id": 10,
            "size_chart": {
                "S": {"chest_cm": [86, 92], "waist_cm": [70, 76]},
                "M": {"chest_cm": [93, 99], "waist_cm": [77, 83]},
            },
            "measurements": {"chest_cm": 95, "waist_cm": 80},
        },
    )
    assert res.status_code == 200
    body = res.json()
    assert body["success"] is True
    assert body["recommended_size"] == "M"
    assert body["is_estimate"] is False

    # FREESIZE
    res_free = client.post(
        "/internal/size/recommend",
        headers=AUTH_HEADER,
        json={"product_id": 11, "size_chart": {"FREESIZE": {}}, "measurements": {}},
    )
    assert res_free.json()["recommended_size"] == "FREESIZE"

    # Insufficient measurements
    res_insuff = client.post(
        "/internal/size/recommend",
        headers=AUTH_HEADER,
        json={"product_id": 12, "measurements": {}},
    )
    assert res_insuff.json()["success"] is False
    assert res_insuff.json()["error_code"] == "SIZE_DATA_INSUFFICIENT"


def test_recommendations_filter_incompatible_products() -> None:
    res = client.post(
        "/internal/recommendations",
        headers=AUTH_HEADER,
        json={
            "model_category": "MALE",
            "color_preference": "blue",
            "catalogue": [
                {"product_id": 1, "sku": "SAREE-1", "name": "Blue Saree", "classification": "FEMALE_EXCLUSIVE", "garment_category": "saree", "color": "blue", "tryon_eligible": True},
                {"product_id": 2, "sku": "KIDS-1", "name": "Blue Kids Tee", "classification": "KIDS_EXCLUSIVE", "garment_category": "tshirt", "color": "blue", "tryon_eligible": True},
                {"product_id": 3, "sku": "SHIRT-1", "name": "Blue Formal Shirt", "classification": "MALE_EXCLUSIVE", "garment_category": "shirt", "color": "blue", "tryon_eligible": True},
            ],
        },
    )
    assert res.status_code == 200
    recs = res.json()["recommendations"]
    assert len(recs) == 1
    assert recs[0]["product_id"] == 3


def test_customer_upload_and_async_tryon_pipeline() -> None:
    front_b64 = _img_to_b64(_make_person_silhouette("FRONT"))
    back_b64 = _img_to_b64(_make_person_silhouette("BACK"))
    side1_b64 = _img_to_b64(_make_person_silhouette("SIDE_1"))
    side2_b64 = _img_to_b64(_make_person_silhouette("SIDE_2"))

    up = client.post(
        "/internal/customer-images",
        headers=AUTH_HEADER,
        json={
            "model_category": "MALE",
            "views": {
                "FRONT": front_b64,
                "BACK": back_b64,
                "SIDE_1": side1_b64,
                "SIDE_2": side2_b64,
            },
        },
    )
    assert up.status_code == 200
    up_data = up.json()
    assert up_data["success"] is True
    token = up_data["session_token"]

    shirt_b64 = _img_to_b64(_make_unfolded_shirt_image())
    job_res = client.post(
        "/internal/tryon",
        headers=AUTH_HEADER,
        json={
            "product_id": 101,
            "sku": "TSHIRT-01",
            "classification": "MALE_EXCLUSIVE",
            "garment_category": "tshirt",
            "model_category": "MALE",
            "selected_size": "M",
            "session_token": token,
            "product_views": {
                "FRONT": shirt_b64,
                "BACK": shirt_b64,
                "SIDE_1": shirt_b64,
                "SIDE_2": shirt_b64,
            },
        },
    )
    assert job_res.status_code == 200
    job_data = job_res.json()
    assert job_data["success"] is True
    job_id = job_data["job_id"]

    # Poll until completed
    for _ in range(20):
        st = client.get(f"/internal/jobs/{job_id}", headers=AUTH_HEADER).json()
        if st["status"] == "COMPLETED":
            break
        time.sleep(0.1)
    assert st["status"] == "COMPLETED"

    final = client.get(f"/internal/jobs/{job_id}/result", headers=AUTH_HEADER).json()
    assert final["success"] is True
    assert final["result_image_base64"] is not None
    assert final["multi_view_limitation_note"]
