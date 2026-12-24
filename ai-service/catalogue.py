"""Central outfit, gender, kids, and accessory compatibility engine."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Optional

VALID_CLASSIFICATIONS = {
    "MALE_EXCLUSIVE",
    "FEMALE_EXCLUSIVE",
    "UNISEX",
    "KIDS_EXCLUSIVE",
}

VALID_MODEL_CATEGORIES = {"MALE", "FEMALE", "KIDS"}

MALE_ALLOWED_CATEGORIES = {
    "dhoti",
    "veshti",
    "sherwani",
    "shirt",
    "tshirt",
    "pants",
    "trousers",
    "jeans",
    "belt",
    "sunglasses",
    "spectacles",
    "cap",
    "hat",
    "traditional",
}

MALE_BLOCKED_CATEGORIES = {
    "saree",
    "chudidhar",
    "kurti",
    "dress",
    "handbag",
}

FEMALE_ALLOWED_CATEGORIES = {
    "saree",
    "chudidhar",
    "kurti",
    "dress",
    "traditional",
    "handbag",
    "shirt",
    "tshirt",
    "pants",
    "trousers",
    "jeans",
    "belt",
    "sunglasses",
    "spectacles",
    "cap",
    "hat",
}

FEMALE_BLOCKED_CATEGORIES = {
    "dhoti",
    "veshti",
    "sherwani",
}

KIDS_ALLOWED_CATEGORIES = {
    "shirt",
    "tshirt",
    "trousers",
    "pants",
    "jeans",
    "dress",
    "traditional",
    "sunglasses",
    "spectacles",
    "cap",
    "hat",
    "belt",
    "handbag",  # Only if product classification is KIDS_EXCLUSIVE
}

UNISEX_ACCESSORIES = {"sunglasses", "spectacles", "cap", "hat", "belt"}
ALL_ACCESSORIES = UNISEX_ACCESSORIES | {"handbag"}
ALL_SUPPORTED_CATEGORIES = MALE_ALLOWED_CATEGORIES | FEMALE_ALLOWED_CATEGORIES | KIDS_ALLOWED_CATEGORIES


@dataclass(frozen=True)
class CompatibilityDecision:
    compatible: bool
    error_code: Optional[str] = None
    message: str = "Compatible"


def check_compatibility(
    model_category: str,
    classification: Optional[str],
    garment_category: Optional[str],
) -> CompatibilityDecision:
    """Enforce strict gender, kids/adult, and accessory compatibility rules."""
    model = (model_category or "").strip().upper()
    cls = (classification or "").strip().upper()
    cat = (garment_category or "").strip().lower()

    if model not in VALID_MODEL_CATEGORIES:
        return CompatibilityDecision(
            compatible=False,
            error_code="UNSUPPORTED_CATEGORY",
            message=f"Unsupported model category: {model_category}",
        )

    if cls not in VALID_CLASSIFICATIONS:
        return CompatibilityDecision(
            compatible=False,
            error_code="PRODUCT_CLASSIFICATION_MISSING",
            message="Product compatibility classification is missing or invalid.",
        )

    if cat and cat not in ALL_SUPPORTED_CATEGORIES:
        return CompatibilityDecision(
            compatible=False,
            error_code="UNSUPPORTED_CATEGORY",
            message=f"Category '{garment_category}' is not supported for virtual try-on.",
        )

    # Kids / Adult strict separation
    if model == "KIDS":
        if cls != "KIDS_EXCLUSIVE":
            # Suitable unisex accessories may be used if explicitly kids-compatible;
            # adult UNISEX clothing is NOT automatically suitable for kids.
            if not (cls == "UNISEX" and cat in UNISEX_ACCESSORIES):
                return CompatibilityDecision(
                    compatible=False,
                    error_code="KIDS_ADULT_MISMATCH",
                    message="This product is not compatible with the selected model category.",
                )
        if cat == "handbag" and cls != "KIDS_EXCLUSIVE":
            return CompatibilityDecision(
                compatible=False,
                error_code="KIDS_ADULT_MISMATCH",
                message="This product is not compatible with the selected model category.",
            )
        if cat and cat not in KIDS_ALLOWED_CATEGORIES:
            return CompatibilityDecision(
                compatible=False,
                error_code="KIDS_ADULT_MISMATCH",
                message="This product is not compatible with the selected model category.",
            )
        return CompatibilityDecision(compatible=True)

    # Adult models cannot wear KIDS_EXCLUSIVE products
    if cls == "KIDS_EXCLUSIVE":
        return CompatibilityDecision(
            compatible=False,
            error_code="KIDS_ADULT_MISMATCH",
            message="This product is not compatible with the selected model category.",
        )

    # Male rules
    if model == "MALE":
        if cls == "FEMALE_EXCLUSIVE" or cat in MALE_BLOCKED_CATEGORIES:
            return CompatibilityDecision(
                compatible=False,
                error_code="GENDER_OUTFIT_MISMATCH",
                message="Gender: Outfit Not Matched",
            )
        return CompatibilityDecision(compatible=True)

    # Female rules
    if model == "FEMALE":
        if cls == "MALE_EXCLUSIVE" or cat in FEMALE_BLOCKED_CATEGORIES:
            return CompatibilityDecision(
                compatible=False,
                error_code="GENDER_OUTFIT_MISMATCH",
                message="Gender: Outfit Not Matched",
            )
        return CompatibilityDecision(compatible=True)

    return CompatibilityDecision(compatible=True)
