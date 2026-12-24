# Virtual Try-On — Internal Code Workflow

This document explains the internal code workflow of the **Virtual Try-On** Magento 2 extension and Python AI service for manual code review and academic evaluation.

---

## 1. Overall Architecture

```mermaid
flowchart LR
    C[Customer Browser on Magento Product Page] -->|REST /rest/V1/virtual-tryon/*| M[Magento 2 VirtualTryOn_FashionAI]
    A[Magento Admin Product Form] -->|ProductSavePlugin| M
    M -->|HTTPS + Bearer Token| P[Python FastAPI AI Service]
    P --> V[validation.py: Image & Folded Detection]
    P --> K[catalogue.py: Gender/Kids/Accessory Rules]
    P --> S[size_recommendation.py]
    P --> R[recommendations.py]
    P --> T[tryon.py & image_processing.py]
```

## 2. Project Folder Explanation
- `magento-extension/app/code/Virtual Try-On/FashionAI/`:
  - `Api/` & `Api/Data/`: Magento Service Contracts and DTO interfaces.
  - `Model/`: Business logic (`EligibilityManagement`, `CustomerImageManagement`, `SizeRecommendationManagement`, `RecommendationManagement`, `TryonManagement`, `AiClient`, `Config`, `ProductView/ImageValidator`).
  - `Plugin/`: `ProductSavePlugin` intercepts `ProductRepositoryInterface::save`.
  - `Setup/Patch/Data/`: `AddVirtualTryOnProductAttributes` creates EAV attributes.
  - `Block/Product/TryonWidget.php`: Storefront block injecting widget config.
  - `view/frontend/` & `view/adminhtml/`: Storefront PHTML/JS/CSS and Admin form UI component.
  - `etc/`: `module.xml`, `di.xml`, `webapi.xml`, `acl.xml`, `config.xml`, `db_schema.xml`, `adminhtml/system.xml`.
- `ai-service/`:
  - `main.py`: FastAPI routes & Bearer auth.
  - `validation.py`: Base64 decoding, folded garment detection, human/view validation.
  - `catalogue.py`: Central compatibility engine.
  - `size_recommendation.py`: Chart matching & fallback estimation.
  - `recommendations.py`: Compatibility-filtered Magento catalogue ranking.
  - `image_processing.py`: Pose region estimation, garment segmentation, accessory & garment rendering.
  - `tryon.py`: Async job executor & retention cleanup.

## 3. Magento Module Responsibilities
Magento owns commerce state, product attributes, media storage, ACL, store configuration, REST API exposure to the browser, and secure server-to-server calls to Python.

## 4. Widget Rendering Workflow
1. `catalog_product_view.xml` places `TryonWidget` on the product page.
2. `TryonWidget::getEligibility()` invokes `EligibilityManagement::getEligibility()`.
3. `tryon_widget.phtml` renders **Try On with Virtual Try-On** only if `eligible === true`.

## 5. Product Eligibility Workflow

```mermaid
flowchart TD
    S[Start Eligibility Check] --> E{Virtual Try-On Enabled & Product Active?}
    E -- No --> R1[PRODUCT_NOT_AVAILABLE]
    E -- Yes --> T{vto_tryon_required == YES?}
    T -- No --> R2[TRYON_NOT_ENABLED]
    T -- Yes --> C{Classification Set or Kids Category?}
    C -- No --> R3[PRODUCT_CLASSIFICATION_MISSING]
    C -- Yes --> V{All 4 Views Present in VTO_PRODUCT_VIEWS?}
    V -- No --> R4[PRODUCT_VIEW_IMAGES_MISSING]
    V -- Yes --> VAL{All 4 Views validation_status == VALID?}
    VAL -- No --> R5[PRODUCT_VIEW_IMAGE_INVALID]
    VAL -- Yes --> OK[ELIGIBLE: Show Virtual Try-On Widget]
```

## 6. Product Image Upload Workflow
When an admin saves a product with `vto_tryon_required = Yes`, `ProductSavePlugin::afterSave()` calls `ImageValidator::validateAndSyncProductViews()`, which reads the 4 `media_image` attributes, sends them to Python `/internal/validate-product-views`, and updates `VTO_PRODUCT_VIEWS`.

## 7. Customer Image Upload Workflow
Customer accepts privacy consent in `#vto-modal`, uploads 4 views (`FRONT`, `BACK`, `SIDE_1`, `SIDE_2`), and `virtual-tryon-widget.js` posts them to `POST /V1/virtual-tryon/customer-images` -> `CustomerImageManagement` -> Python `/internal/customer-images`.

## 8. Image Validation Workflow
`validation.py` decodes base64 to BGR via Pillow/OpenCV, checks dimensions/format/size, verifies lighting and foreground presence, rejects multi-person ambiguity, and checks `FRONT` vs `BACK` orientation using Haar cascades (`CUSTOMER_VIEW_MISMATCH`).

## 9. Gender Compatibility Workflow
`catalogue.py::check_compatibility()` blocks `FEMALE_EXCLUSIVE` and female-specific categories (`saree`, `chudidhar`, `kurti`, `dress`, `handbag`) for `MALE` models (`GENDER_OUTFIT_MISMATCH`), and blocks `MALE_EXCLUSIVE` / `dhoti` / `veshti` / `sherwani` for `FEMALE` models.

## 10. Kids Eligibility Workflow
`KIDS` models only accept `KIDS_EXCLUSIVE` products (plus `UNISEX` unisex accessories). Adult models cannot wear `KIDS_EXCLUSIVE` products (`KIDS_ADULT_MISMATCH`).

## 11. Accessory Compatibility Workflow
`sunglasses`, `spectacles`, `cap`, `hat`, and `belt` are allowed across Male/Female/Kids (when kids-compatible). `handbag` is allowed for Female and `KIDS_EXCLUSIVE` only.

## 12. Size Recommendation Workflow
`SizeRecommendationManagement` passes the product's `vto_size_chart` (if set) and customer measurements to `size_recommendation.py`, returning `XS`–`XXL` or `FREESIZE` with confidence and estimate flags.

## 13. Recommendation Workflow
`RecommendationManagement` loads active Magento products via `ProductRepositoryInterface`, sends them to `recommendations.py`, which filters by `check_compatibility()` first and ranks by colour, size, category, and style.

## 14. Virtual Try-On Workflow

```mermaid
sequenceDiagram
    participant U as Customer Browser
    participant M as Magento REST API
    participant P as Python AI Service
    U->>M: POST /V1/virtual-tryon/tryon
    M->>M: Re-verify Eligibility & Load 4 Product Views
    M->>P: POST /internal/tryon
    P->>P: Check Compatibility & Queue Async Job
    P-->>M: {job_id, status: PENDING}
    M-->>U: {job_id, status: PENDING}
    loop Poll Every 1.5s
        U->>M: GET /V1/virtual-tryon/jobs/{job_id}
        M->>P: GET /internal/jobs/{job_id}
        P-->>U: {status: PROCESSING/COMPLETED, progress_percent}
    end
    U->>M: GET /V1/virtual-tryon/jobs/{job_id}/result
    M->>P: GET /internal/jobs/{job_id}/result
    P-->>U: {result_image_base64, multi_view_limitation_note}
```

## 15. AI Inference Workflow
`tryon.py` computes cross-view consistency across the 4 product views, then routes accessories to `render_accessory_tryon()` (face/head/waist/shoulder placement) and garments to `render_garment_tryon()` (pose-aligned transfer), documenting CPU/single-view limitations explicitly.

## 16. Job Management
Jobs are tracked both in Python (`_JOBS` with retention cleanup) and in Magento's `VTO_TRYON_JOBS` table (`PENDING`, `PROCESSING`, `COMPLETED`, `FAILED`).

## 17. Error Handling
All errors use standardized codes (`GENDER_OUTFIT_MISMATCH`, `KIDS_ADULT_MISMATCH`, `FOLDED_CLOTHING_IMAGE`, `INVALID_IMAGE`, `CUSTOMER_VIEW_MISMATCH`, `PRODUCT_VIEW_IMAGES_MISSING`, etc.) without exposing stack traces.

## 18. Security
- No Python credentials in browser JS.
- Encrypted Bearer token in Magento Admin config.
- Explicit customer consent, no raw image logging, private temp storage with automatic retention deletion.

## 19. Testing
- Python `pytest` suite in `ai-service/tests/test_VTO_ai.py`.
- Magento PHPUnit unit tests in `magento-extension/app/code/Virtual Try-On/FashionAI/Test/Unit/`.
