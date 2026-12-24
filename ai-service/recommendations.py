"""AI fashion recommendation engine operating exclusively on Magento catalogue items."""

from __future__ import annotations

from typing import Any, Dict, List, Optional

from catalogue import check_compatibility


def rank_recommendations(
    model_category: str,
    catalogue: List[Dict[str, Any]],
    occasion: Optional[str] = None,
    theme: Optional[str] = None,
    color_preference: Optional[str] = None,
    style_preference: Optional[str] = None,
    size_preference: Optional[str] = None,
    product_category: Optional[str] = None,
    limit: int = 12,
) -> List[Dict[str, Any]]:
    """Filter Magento catalogue by strict compatibility first, then rank by preferences."""
    scored: List[tuple[float, Dict[str, Any]]] = []

    color_pref = (color_preference or "").strip().lower()
    cat_pref = (product_category or "").strip().lower()
    size_pref = (size_preference or "").strip().upper()
    style_pref = (style_preference or "").strip().lower()
    occasion_pref = (occasion or "").strip().lower()
    theme_pref = (theme or "").strip().lower()

    for item in catalogue:
        decision = check_compatibility(
            model_category=model_category,
            classification=item.get("classification"),
            garment_category=item.get("garment_category"),
        )
        if not decision.compatible:
            continue

        score = 1.0
        item_cat = str(item.get("garment_category") or "").lower()
        item_color = str(item.get("color") or "").lower()
        item_colors = [str(c).lower() for c in (item.get("colors") or [])]
        item_name = str(item.get("name") or "").lower()
        item_desc = str(item.get("description") or "").lower()
        sizes = [str(s).upper() for s in (item.get("available_sizes") or [])]

        if cat_pref and item_cat == cat_pref:
            score += 3.0
        if color_pref and (color_pref in item_color or any(color_pref in c for c in item_colors)):
            score += 2.5
        if size_pref and size_pref in sizes:
            score += 2.0
        if style_pref and (style_pref in item_name or style_pref in item_desc):
            score += 1.5
        if occasion_pref and (occasion_pref in item_name or occasion_pref in item_desc):
            score += 1.0
        if theme_pref and (theme_pref in item_name or theme_pref in item_desc):
            score += 1.0
        if item.get("tryon_eligible"):
            score += 0.5

        scored.append((score, item))

    scored.sort(key=lambda pair: pair[0], reverse=True)
    return [pair[1] for pair in scored[:limit]]
