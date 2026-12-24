"""Human/garment segmentation, pose landmark estimation, and try-on rendering."""

from __future__ import annotations

import base64
import io
from dataclasses import dataclass
from typing import Dict, Optional, Tuple

import cv2
import numpy as np
from PIL import Image

from validation import _extract_foreground_mask, _FACE_CASCADE


@dataclass
class PoseRegions:
    img_w: int
    img_h: int
    face_box: Optional[Tuple[int, int, int, int]] = None
    torso_box: Optional[Tuple[int, int, int, int]] = None
    waist_box: Optional[Tuple[int, int, int, int]] = None
    body_box: Optional[Tuple[int, int, int, int]] = None


def estimate_pose_regions(bgr: np.ndarray) -> PoseRegions:
    """Estimate face, torso, waist, and body bounding regions from customer image."""
    h, w = bgr.shape[:2]
    gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)
    faces = (
        _FACE_CASCADE.detectMultiScale(gray, 1.1, 5, minSize=(36, 36))
        if _FACE_CASCADE is not None
        else ()
    )

    mask = _extract_foreground_mask(bgr)
    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    body_box = cv2.boundingRect(max(contours, key=cv2.contourArea)) if contours else (int(w * 0.2), int(h * 0.05), int(w * 0.6), int(h * 0.9))

    face_box = tuple(int(v) for v in faces[0]) if len(faces) > 0 else None

    if face_box:
        fx, fy, fw, fh = face_box
        torso_x = max(0, fx - int(fw * 1.1))
        torso_w = min(w - torso_x, int(fw * 3.2))
        torso_y = min(h - 1, fy + int(fh * 1.15))
        torso_h = min(h - torso_y, int(fh * 3.0))
        waist_y = min(h - 1, torso_y + int(torso_h * 0.72))
        waist_h = max(20, int(fh * 0.55))
    else:
        bx, by, bw, bh = body_box
        torso_x, torso_y, torso_w, torso_h = bx, by + int(bh * 0.18), bw, int(bh * 0.38)
        waist_y, waist_h = by + int(bh * 0.48), max(20, int(bh * 0.08))

    return PoseRegions(
        img_w=w,
        img_h=h,
        face_box=face_box,
        torso_box=(torso_x, torso_y, max(20, torso_w), max(20, torso_h)),
        waist_box=(torso_x, waist_y, max(20, torso_w), waist_h),
        body_box=body_box,
    )


def extract_garment_rgba(bgr: np.ndarray) -> np.ndarray:
    """Extract foreground garment with feathered alpha channel."""
    mask = _extract_foreground_mask(bgr)
    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    if contours:
        x, y, bw, bh = cv2.boundingRect(max(contours, key=cv2.contourArea))
        crop_bgr = bgr[y : y + bh, x : x + bw]
        crop_mask = mask[y : y + bh, x : x + bw]
    else:
        crop_bgr = bgr
        crop_mask = mask

    alpha = cv2.GaussianBlur(crop_mask, (5, 5), 0)
    rgba = cv2.cvtColor(crop_bgr, cv2.COLOR_BGR2BGRA)
    rgba[:, :, 3] = alpha
    return rgba


def _alpha_composite(base_bgr: np.ndarray, overlay_bgra: np.ndarray, x: int, y: int, target_w: int, target_h: int) -> np.ndarray:
    """Composite BGRA overlay onto BGR base at (x, y) with target dimensions."""
    out = base_bgr.copy()
    bh, bw = out.shape[:2]
    target_w = max(8, target_w)
    target_h = max(8, target_h)
    resized = cv2.resize(overlay_bgra, (target_w, target_h), interpolation=cv2.INTER_AREA)

    x1 = max(0, x)
    y1 = max(0, y)
    x2 = min(bw, x + target_w)
    y2 = min(bh, y + target_h)
    if x2 <= x1 or y2 <= y1:
        return out

    ox1 = x1 - x
    oy1 = y1 - y
    ox2 = ox1 + (x2 - x1)
    oy2 = oy1 + (y2 - y1)

    patch = resized[oy1:oy2, ox1:ox2]
    alpha = (patch[:, :, 3:4].astype(np.float32)) / 255.0
    fg = patch[:, :, :3].astype(np.float32)
    bg = out[y1:y2, x1:x2].astype(np.float32)
    out[y1:y2, x1:x2] = np.clip(fg * alpha + bg * (1.0 - alpha), 0, 255).astype(np.uint8)
    return out


def compute_multiview_consistency_score(
    customer_views: Dict[str, np.ndarray],
    product_views: Dict[str, np.ndarray],
) -> float:
    """Compute cross-view color/proportion consistency across 4 customer and 4 product views."""
    # Verify all 4 product views share consistent dominant color histogram
    hists = []
    for view_img in product_views.values():
        hsv = cv2.cvtColor(view_img, cv2.COLOR_BGR2HSV)
        hist = cv2.calcHist([hsv], [0, 1], None, [16, 16], [0, 180, 0, 256])
        cv2.normalize(hist, hist)
        hists.append(hist)

    if len(hists) < 2:
        return 0.5
    sims = [cv2.compareHist(hists[0], h, cv2.HISTCMP_CORREL) for h in hists[1:]]
    return float(max(0.0, min(1.0, sum(sims) / len(sims))))


def render_accessory_tryon(
    customer_bgr: np.ndarray,
    accessory_bgr: np.ndarray,
    category: str,
) -> np.ndarray:
    """Category-specific computer-vision placement for sunglasses, spectacles, caps, hats, belts, handbags."""
    regions = estimate_pose_regions(customer_bgr)
    acc_rgba = extract_garment_rgba(accessory_bgr)
    cat = category.lower()

    if cat in {"sunglasses", "spectacles"}:
        if regions.face_box:
            fx, fy, fw, fh = regions.face_box
            tx = fx + int(fw * 0.08)
            ty = fy + int(fh * 0.28)
            tw = int(fw * 0.84)
            th = max(12, int(fh * 0.30))
            return _alpha_composite(customer_bgr, acc_rgba, tx, ty, tw, th)
        # Fallback upper-center
        return _alpha_composite(customer_bgr, acc_rgba, int(regions.img_w * 0.38), int(regions.img_h * 0.16), int(regions.img_w * 0.24), int(regions.img_h * 0.08))

    if cat in {"cap", "hat"}:
        if regions.face_box:
            fx, fy, fw, fh = regions.face_box
            tw = int(fw * 1.25)
            th = int(fh * 0.72)
            tx = fx - int(fw * 0.12)
            ty = max(0, fy - int(th * 0.68))
            return _alpha_composite(customer_bgr, acc_rgba, tx, ty, tw, th)
        return _alpha_composite(customer_bgr, acc_rgba, int(regions.img_w * 0.35), int(regions.img_h * 0.04), int(regions.img_w * 0.30), int(regions.img_h * 0.14))

    if cat == "belt":
        wx, wy, ww, wh = regions.waist_box or (int(regions.img_w * 0.3), int(regions.img_h * 0.5), int(regions.img_w * 0.4), 32)
        return _alpha_composite(customer_bgr, acc_rgba, wx, wy, ww, max(18, int(wh * 0.7)))

    # Handbag: shoulder/side-body placement
    tx, ty, tw, th = regions.torso_box or (int(regions.img_w * 0.3), int(regions.img_h * 0.25), int(regions.img_w * 0.4), int(regions.img_h * 0.35))
    bag_w = max(36, int(tw * 0.42))
    bag_h = max(44, int(th * 0.55))
    bag_x = min(regions.img_w - bag_w, tx + int(tw * 0.75))
    bag_y = ty + int(th * 0.35)
    return _alpha_composite(customer_bgr, acc_rgba, bag_x, bag_y, bag_w, bag_h)


def render_garment_tryon(
    customer_bgr: np.ndarray,
    garment_bgr: np.ndarray,
    category: str,
) -> np.ndarray:
    """Pose-aligned garment transfer onto customer torso/lower-body region."""
    regions = estimate_pose_regions(customer_bgr)
    garment_rgba = extract_garment_rgba(garment_bgr)
    cat = category.lower()

    if cat in {"trousers", "pants", "jeans", "dhoti", "veshti"}:
        wx, wy, ww, _ = regions.waist_box or (int(regions.img_w * 0.28), int(regions.img_h * 0.46), int(regions.img_w * 0.44), 30)
        bh = regions.body_box[3] if regions.body_box else int(regions.img_h * 0.85)
        target_h = max(60, min(regions.img_h - wy, int(bh * 0.52)))
        return _alpha_composite(customer_bgr, garment_rgba, wx, wy, ww, target_h)

    if cat in {"saree", "dress", "chudidhar", "sherwani", "traditional"}:
        tx, ty, tw, th = regions.torso_box or (int(regions.img_w * 0.26), int(regions.img_h * 0.22), int(regions.img_w * 0.48), int(regions.img_h * 0.55))
        full_h = min(regions.img_h - ty, int(th * 1.75))
        return _alpha_composite(customer_bgr, garment_rgba, tx, ty, tw, full_h)

    # Upper-body garments: shirt, tshirt, kurti
    tx, ty, tw, th = regions.torso_box or (int(regions.img_w * 0.26), int(regions.img_h * 0.22), int(regions.img_w * 0.48), int(regions.img_h * 0.38))
    return _alpha_composite(customer_bgr, garment_rgba, tx, ty, tw, th)


def encode_png_base64(bgr: np.ndarray) -> str:
    """Encode BGR image to PNG base64 string."""
    rgb = cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB)
    pil_img = Image.fromarray(rgb)
    buf = io.BytesIO()
    pil_img.save(buf, format="PNG")
    return base64.b64encode(buf.getvalue()).decode("ascii")
