"""Size recommendation engine using Magento product size charts with fallback."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Dict, Optional

STANDARD_SIZES = ["XS", "S", "M", "L", "XL", "XXL"]

DEFAULT_SIZE_CHART: Dict[str, Dict[str, tuple[float, float]]] = {
    "XS": {"chest_cm": (80, 86), "waist_cm": (64, 70), "height_cm": (150, 165), "weight_kg": (42, 54)},
    "S": {"chest_cm": (86, 92), "waist_cm": (70, 76), "height_cm": (158, 172), "weight_kg": (52, 62)},
    "M": {"chest_cm": (92, 98), "waist_cm": (76, 84), "height_cm": (165, 178), "weight_kg": (60, 72)},
    "L": {"chest_cm": (98, 106), "waist_cm": (84, 92), "height_cm": (170, 184), "weight_kg": (70, 84)},
    "XL": {"chest_cm": (106, 114), "waist_cm": (92, 100), "height_cm": (174, 190), "weight_kg": (82, 96)},
    "XXL": {"chest_cm": (114, 124), "waist_cm": (100, 112), "height_cm": (176, 198), "weight_kg": (94, 118)},
}


@dataclass(frozen=True)
class SizeAdvice:
    success: bool
    recommended_size: Optional[str] = None
    reason: str = ""
    is_estimate: bool = False
    confidence: Optional[float] = None
    measurement_comparison: Optional[Dict[str, Any]] = None
    error_code: Optional[str] = None


def recommend_size(
    measurements: Dict[str, Optional[float]],
    product_size_chart: Optional[Dict[str, Any]] = None,
    enable_fallback: bool = True,
) -> SizeAdvice:
    """Recommend XS-XXL or FREESIZE from product size chart or configurable fallback."""
    if product_size_chart and "FREESIZE" in product_size_chart:
        return SizeAdvice(
            success=True,
            recommended_size="FREESIZE",
            reason="This product uses the catalogue FREESIZE designation. Physical fit is not guaranteed.",
            is_estimate=False,
            confidence=None,
            measurement_comparison={"designation": "FREESIZE"},
        )

    provided = {k: v for k, v in measurements.items() if v is not None and v > 0}
    if not provided:
        return SizeAdvice(
            success=False,
            error_code="SIZE_DATA_INSUFFICIENT",
            reason="Please provide at least one body measurement (chest, waist, height, or weight).",
        )

    is_estimate = False
    chart = product_size_chart
    if not chart:
        if not enable_fallback:
            return SizeAdvice(
                success=False,
                error_code="SIZE_DATA_INSUFFICIENT",
                reason="Product size chart is unavailable and fallback estimation is disabled.",
            )
        chart = DEFAULT_SIZE_CHART
        is_estimate = True

    best_size = None
    best_score = float("inf")
    best_comparison: Dict[str, Any] = {}

    for size_label, ranges in chart.items():
        if not isinstance(ranges, dict):
            continue
        score = 0.0
        matched_dims = 0
        comparison: Dict[str, Any] = {}

        for dim, val in provided.items():
            bounds = ranges.get(dim)
            if isinstance(bounds, (list, tuple)) and len(bounds) == 2:
                lo, hi = float(bounds[0]), float(bounds[1])
                mid = (lo + hi) / 2.0
                span = max(1.0, (hi - lo) / 2.0)
                dist = abs(val - mid) / span
                score += dist
                matched_dims += 1
                comparison[dim] = {
                    "customer": val,
                    "chart_min": lo,
                    "chart_max": hi,
                    "within_range": lo <= val <= hi,
                }

        if matched_dims > 0:
            avg_score = score / matched_dims
            if avg_score < best_score:
                best_score = avg_score
                best_size = size_label
                best_comparison = comparison

    if not best_size:
        return SizeAdvice(
            success=False,
            error_code="SIZE_DATA_INSUFFICIENT",
            reason="Available measurements could not be matched against the product size chart.",
        )

    confidence = round(max(0.35, min(0.95, 1.0 - (best_score * 0.25))), 2)
    note = " (estimated using standard fallback chart)" if is_estimate else " (matched against Magento product size chart)"
    return SizeAdvice(
        success=True,
        recommended_size=best_size,
        reason=f"Best match for your measurements{note}. Physical fit is an estimate.",
        is_estimate=is_estimate,
        confidence=confidence,
        measurement_comparison=best_comparison,
    )
