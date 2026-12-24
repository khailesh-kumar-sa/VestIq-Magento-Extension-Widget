"""Image decoding, folded garment detection, and customer multi-view validation."""

from __future__ import annotations

import base64
import binascii
import io
import os
from dataclasses import dataclass
from typing import Optional, Tuple

import cv2
import numpy as np
from PIL import Image, UnidentifiedImageError

ALLOWED_PIL_FORMATS = {"JPEG", "PNG", "WEBP"}
MIN_DIM = 128
MAX_DIM = 8192


def _load_cascade(filename: str):
    cls = getattr(cv2, "CascadeClassifier", None) or getattr(
        getattr(cv2, "objdetect", None), "CascadeClassifier", None
    )
    data_dir = getattr(getattr(cv2, "data", None), "haarcascades", None)
    if cls and data_dir:
        path = os.path.join(data_dir, filename)
        if os.path.exists(path):
            return cls(path)
    return None


_FACE_CASCADE = _load_cascade("haarcascade_frontalface_default.xml")
_PROFILE_CASCADE = _load_cascade("haarcascade_profileface.xml")
_UPPERBODY_CASCADE = _load_cascade("haarcascade_upperbody.xml")


@dataclass(frozen=True)
class ValidationOutcome:
    valid: bool
    error_code: Optional[str] = None
    message: str = "OK"


def decode_base64_image(
    data: str, max_bytes: int = 10 * 1024 * 1024
) -> Tuple[Optional[np.ndarray], Optional[ValidationOutcome]]:
    """Decode base64 image string into an OpenCV BGR array."""
    if not data or not isinstance(data, str):
        return None, ValidationOutcome(False, "INVALID_IMAGE", "Empty image payload.")

    raw_b64 = data.split(",", 1)[1] if "," in data and data.startswith("data:") else data
    try:
        raw_bytes = base64.b64decode(raw_b64, validate=True)
    except (binascii.Error, ValueError):
        return None, ValidationOutcome(False, "INVALID_IMAGE", "Malformed base64 image data.")

    if len(raw_bytes) == 0 or len(raw_bytes) > max_bytes:
        return None, ValidationOutcome(
            False, "INVALID_IMAGE", "Image size is empty or exceeds maximum limit."
        )

    try:
        with Image.open(io.BytesIO(raw_bytes)) as pil_img:
            if pil_img.format not in ALLOWED_PIL_FORMATS:
                return None, ValidationOutcome(
                    False,
                    "INVALID_IMAGE",
                    f"Unsupported image format: {pil_img.format}.",
                )
            rgb = pil_img.convert("RGB")
            w, h = rgb.size
            if w < MIN_DIM or h < MIN_DIM or w > MAX_DIM or h > MAX_DIM:
                return None, ValidationOutcome(
                    False,
                    "INVALID_IMAGE",
                    f"Image dimensions {w}x{h} are outside allowed bounds ({MIN_DIM}-{MAX_DIM}).",
                )
            bgr = cv2.cvtColor(np.array(rgb), cv2.COLOR_RGB2BGR)
            return bgr, None
    except (UnidentifiedImageError, OSError, ValueError):
        return None, ValidationOutcome(
            False, "INVALID_IMAGE", "Unable to decode image file."
        )


def _extract_foreground_mask(bgr: np.ndarray) -> np.ndarray:
    """Segment the primary foreground object from the background."""
    gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)
    h, w = gray.shape

    # Estimate background color from image border pixels
    border = np.concatenate([gray[0, :], gray[-1, :], gray[:, 0], gray[:, -1]])
    bg_median = float(np.median(border))

    diff = np.abs(gray.astype(np.float32) - bg_median)
    mask = (diff > 18.0).astype(np.uint8) * 255

    if np.count_nonzero(mask) < 0.03 * h * w:
        # Fallback to Otsu adaptive threshold
        blur = cv2.GaussianBlur(gray, (5, 5), 0)
        _, mask = cv2.threshold(blur, 0, 255, cv2.THRESH_BINARY_INV + cv2.THRESH_OTSU)

    kernel = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (5, 5))
    mask = cv2.morphologyEx(mask, cv2.MORPH_CLOSE, kernel)
    mask = cv2.morphologyEx(mask, cv2.MORPH_OPEN, kernel)
    return mask


def validate_product_garment_image(
    bgr: np.ndarray,
    enable_folded_detection: bool = True,
) -> ValidationOutcome:
    """Validate that a product image contains a clearly visible, unfolded garment."""
    h, w = bgr.shape[:2]
    mask = _extract_foreground_mask(bgr)
    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)

    if not contours:
        return ValidationOutcome(
            False,
            "GARMENT_NOT_DETECTED",
            "No garment or accessory could be detected in the product image.",
        )

    largest = max(contours, key=cv2.contourArea)
    area = float(cv2.contourArea(largest))
    img_area = float(h * w)
    area_ratio = area / img_area

    if area_ratio < 0.04:
        return ValidationOutcome(
            False,
            "GARMENT_NOT_DETECTED",
            "Garment region is too small or not detected.",
        )

    if area_ratio > 0.96:
        return ValidationOutcome(
            False,
            "GARMENT_NOT_VISIBLE",
            "Garment boundaries are obscured or cropped out of frame.",
        )

    if enable_folded_detection:
        x, y, bw, bh = cv2.boundingRect(largest)
        rect_area = float(max(1, bw * bh))
        extent = area / rect_area  # How tightly the contour fills its bounding rectangle
        aspect = float(bw) / float(max(1, bh))

        hull = cv2.convexHull(largest)
        hull_area = float(max(1.0, cv2.contourArea(hull)))
        solidity = area / hull_area

        # Folded clothes on a table/package form a compact, high-extent, high-solidity rectangle
        # (typically extent >= 0.80 and solidity >= 0.90 with near-square or landscape box).
        if extent >= 0.82 and solidity >= 0.91 and 0.65 <= aspect <= 1.85:
            return ValidationOutcome(
                False,
                "FOLDED_CLOTHING_IMAGE",
                "Please upload an image of the complete, unfolded and clearly visible garment. Folded clothing images are not accepted.",
            )

    return ValidationOutcome(True, None, "Valid unfolded garment image.")


def validate_customer_photo(
    bgr: np.ndarray,
    expected_view: str,
    check_view_mismatch: bool = True,
) -> ValidationOutcome:
    """Validate lighting, human presence, single-person constraint, and view orientation."""
    gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)
    mean_luma = float(np.mean(gray))
    if mean_luma < 25.0 or mean_luma > 245.0:
        return ValidationOutcome(
            False,
            "INVALID_IMAGE",
            "Photograph lighting is too dark or overexposed for accurate try-on.",
        )

    # Check foreground presence (human silhouette)
    mask = _extract_foreground_mask(bgr)
    fg_ratio = float(np.count_nonzero(mask)) / float(mask.size)
    if fg_ratio < 0.05:
        return ValidationOutcome(
            False,
            "INVALID_IMAGE",
            "No human subject detected in the uploaded photograph.",
        )

    faces = (
        _FACE_CASCADE.detectMultiScale(
            gray, scaleFactor=1.1, minNeighbors=5, minSize=(36, 36)
        )
        if _FACE_CASCADE is not None
        else ()
    )
    if len(faces) > 1:
        return ValidationOutcome(
            False,
            "INVALID_IMAGE",
            "Multiple people detected in photograph. Please upload a solo photograph.",
        )

    if check_view_mismatch:
        view = expected_view.upper()
        has_frontal_face = len(faces) == 1

        if view == "BACK" and has_frontal_face:
            return ValidationOutcome(
                False,
                "CUSTOMER_VIEW_MISMATCH",
                "A front-facing photograph was uploaded into the BACK view slot. Please upload a back-view photograph.",
            )

        if view == "FRONT" and not has_frontal_face and _FACE_CASCADE is not None:
            # Check if upper body is present without frontal face (likely back view)
            profiles = (
                _PROFILE_CASCADE.detectMultiScale(
                    gray, scaleFactor=1.1, minNeighbors=4, minSize=(36, 36)
                )
                if _PROFILE_CASCADE is not None
                else ()
            )
            upper = (
                _UPPERBODY_CASCADE.detectMultiScale(
                    gray, scaleFactor=1.1, minNeighbors=3, minSize=(60, 60)
                )
                if _UPPERBODY_CASCADE is not None
                else ()
            )
            if len(profiles) > 0 or len(upper) > 0:
                return ValidationOutcome(
                    False,
                    "CUSTOMER_VIEW_MISMATCH",
                    "Frontal face not detected in FRONT view slot. Please upload a clear front-facing photograph.",
                )

    return ValidationOutcome(True, None, f"Valid {expected_view} customer photograph.")
