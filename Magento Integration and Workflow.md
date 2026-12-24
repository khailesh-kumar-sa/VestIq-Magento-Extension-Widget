# Virtual Try-On — Magento Integration and Workflow

**Brand:** Virtual Try-On — *Intelligence Meets Style*  
**Module:** `VirtualTryOn_FashionAI` (`virtualtryon/module-fashion-ai`)

---

## 1. What Virtual Try-On Is
Virtual Try-On is an AI-powered multi-view Virtual Try-On and fashion recommendation extension for **Magento 2 / Adobe Commerce**. It integrates directly into an existing Magento storefront and Admin workflow without creating a separate e-commerce site or duplicating the product catalogue.

## 2. Magento Extension Architecture
The module lives under `magento-extension/app/code/Virtual Try-On/FashionAI/` and uses standard Magento 2 mechanisms:
- **Service Contracts (`Api/`, `Api/Data/`)**: Strongly typed interfaces exposed via `etc/webapi.xml`.
- **Dependency Injection (`etc/di.xml`)**: Binds interfaces to `Model/*` implementations and registers `Plugin/ProductSavePlugin` on `Magento\Catalog\Api\ProductRepositoryInterface`.
- **Declarative Schema (`etc/db_schema.xml`)**: Defines `VTO_PRODUCT_VIEWS` (product multi-view image references & validation status) and `VTO_TRYON_JOBS` (asynchronous job tracking).
- **Data Patch (`Setup/Patch/Data/AddVirtualTryOnProductAttributes.php`)**: Adds product attributes to the Magento catalog EAV entity.
- **Admin Configuration (`etc/adminhtml/system.xml`, `etc/acl.xml`)**: Adds **Stores > Configuration > Virtual Try-On > Virtual Try-On**.

## 3. Storefront Widget Architecture
- `Block/Product/TryonWidget.php` queries server-side `EligibilityManagementInterface::getEligibility($productId)`.
- `view/frontend/layout/catalog_product_view.xml` injects `tryon_widget.phtml` into `product.info.main`.
- `view/frontend/web/js/virtual-tryon-widget.js` and `virtual-tryon-widget.css` render the **Try On with Virtual Try-On** button and modal inside the existing product page, communicating exclusively with `/rest/V1/virtual-tryon/*`.

## 4. Product Eligibility Checkbox
- Attribute code: `vto_tryon_required` (Label: **Enable Virtual Try-On**, Boolean Yes/No).
- Setting it to **Yes** marks the product as a try-on candidate, but it remains **ineligible** until all 4 product views are uploaded, validated, and classification is set.

## 5. Four Product-View Image Uploads
In Magento Admin (**Catalog > Products > Edit > Virtual Try-On**), the administrator uploads:
1. `vto_view_front` (**FRONT**)
2. `vto_view_back` (**BACK**)
3. `vto_view_side1` (**SIDE 1**)
4. `vto_view_side2` (**SIDE 2**)

## 6. How Product Views Are Stored
Images are stored in Magento's native `pub/media/catalog/product/` storage and indexed in `VTO_PRODUCT_VIEWS` by `product_id`, `sku`, `view_type`, `image_path`, `validation_status` (`VALID`/`INVALID`/`PENDING`), and `validation_error`.

## 7. How the Widget Is Displayed on Eligible Products
`TryonWidget.php` renders the active **Try On with Virtual Try-On** button only when `eligible === true`. If `vto_tryon_required` is enabled but views are missing/invalid, a non-interactive notice is shown; otherwise, nothing is rendered.

## 8. How Customers Open the Widget
Clicking **Try On with Virtual Try-On** opens `#vto-modal` directly on the product page without leaving the Magento storefront.

## 9. Customer Multi-View Image Uploads
The modal provides 4 upload slots (`FRONT`, `BACK`, `SIDE_1`, `SIDE_2`) with pose guidance, live preview/replacement, and mandatory explicit privacy consent before calling `POST /rest/V1/virtual-tryon/customer-images`.

## 10. Magento REST API Endpoints
| Endpoint | Method | Purpose |
|---|---|---|
| `/V1/virtual-tryon/products/{productId}/eligibility` | `GET` | Server-side product eligibility & reason codes |
| `/V1/virtual-tryon/customer-images` | `POST` | Consent check + 4-view customer photo validation |
| `/V1/virtual-tryon/recommendations` | `POST` | Compatible Magento catalogue recommendations |
| `/V1/virtual-tryon/size/recommend` | `POST` | Size recommendation (`XS`–`XXL`, `FREESIZE`) |
| `/V1/virtual-tryon/tryon` | `POST` | Start async virtual try-on job |
| `/V1/virtual-tryon/jobs/{jobId}` | `GET` | Poll job status (`PENDING`/`PROCESSING`/`COMPLETED`/`FAILED`) |
| `/V1/virtual-tryon/jobs/{jobId}/result` | `GET` | Retrieve generated try-on image |

Example eligibility check:
```bash
curl -s https://your-magento-store.example/rest/V1/virtual-tryon/products/42/eligibility
```

## 11. Magento-to-Python Communication
`Model/AiClient.php` sends authenticated HTTPS requests (`Authorization: Bearer <token>`) to the Python FastAPI service configured in Magento Admin. Credentials are encrypted via `Magento\Config\Model\Config\Backend\Encrypted` and are never exposed to the browser.

## 12. Product Catalogue Retrieval
`RecommendationManagement.php` uses Magento's `ProductRepositoryInterface::getList()` and `SearchCriteriaBuilder` to retrieve active catalogue products and forwards them to Python for compatibility filtering and ranking.

## 13. Product Compatibility Rules
Enforced server-side in `ai-service/catalogue.py`:
- **Male**: Allowed male & unisex clothing/accessories; blocks `FEMALE_EXCLUSIVE` and `saree`, `chudidhar`, `kurti`, `dress`, `handbag` (`GENDER_OUTFIT_MISMATCH`).
- **Female**: Allowed female & unisex clothing/accessories + `handbag`; blocks `MALE_EXCLUSIVE` and `dhoti`, `veshti`, `sherwani`.
- **Accessories**: `sunglasses`, `spectacles`, `cap`, `hat`, `belt` supported for Male/Female/Kids (when kids-compatible); `handbag` allowed for Female and `KIDS_EXCLUSIVE` only.

## 14. Kids Wear Support
Products classified `KIDS_EXCLUSIVE` or assigned to configured Kids category IDs (`virtual_tryon/category_mapping/kids_category_ids`) are strictly isolated from adult models (`KIDS_ADULT_MISMATCH`).

## 15. Size Recommendation
Uses `vto_size_chart` JSON on the Magento product if present; otherwise falls back to standard size estimation (`is_estimate: true`) when enabled.

## 16. Folded Garment Detection
`validation.py::validate_product_garment_image` uses OpenCV contour extent and solidity analysis to reject folded/packaged garments with `FOLDED_CLOTHING_IMAGE`.

## 17. AI Virtual Try-On Workflow
1. Server-side re-verification of eligibility & compatibility.
2. Async job queued (`PENDING` -> `PROCESSING` -> `COMPLETED`).
3. Accessory categories use landmark-aware CV placement; garments use pose-aligned transfer (with explicit documentation of CPU/single-view limitations).

## 18. Installation Procedure
Copy `magento-extension/app/code/Virtual Try-On/FashionAI` into `<MAGENTO_ROOT>/app/code/Virtual Try-On/FashionAI`, then run:
```bash
php bin/magento module:enable VirtualTryOn_FashionAI
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f
php bin/magento cache:flush
```

## 19. Configuration
1. Start the Python AI service over HTTPS (e.g., behind Nginx/Caddy TLS termination):
   ```bash
   cd ai-service
   cp .env.example .env
   uvicorn main:app --host 127.0.0.1 --port 8443
   ```
2. In Magento Admin: **Stores > Configuration > Virtual Try-On > Virtual Try-On**:
   - Set **Enable Virtual Try-On** = `Yes`
   - Set **AI Service Base URL** = `https://ai-internal.example`
   - Set **Service Authentication Token** = matching `VTO_API_TOKEN`
   - Set **Kids Wear Category IDs** to the professor's existing Magento Kids category IDs.

## 20. Testing
- **Python AI Service**:
  ```bash
  cd ai-service && pytest -v
  ```
- **Magento PHPUnit**:
  ```bash
  vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/Virtual Try-On/FashionAI/Test/Unit
  ```

## 21. Staging Deployment
Deploy module to staging Magento instance, verify `bin/magento setup:upgrade` applies `VTO_PRODUCT_VIEWS` and `VTO_TRYON_JOBS` tables, test with 1 eligible product and 1 ineligible product.

## 22. Production Deployment
Enable Magento maintenance mode (`bin/magento maintenance:enable`), deploy code, run `setup:upgrade`, `setup:di:compile`, `setup:static-content:deploy`, verify HTTPS certificate verification (`verify_ssl = Yes`), and disable maintenance mode.

## 23. Disabling and Rollback
- **Soft disable**: Set **Stores > Configuration > Virtual Try-On > Virtual Try-On > Enable** = `No`.
- **Full module disable**:
  ```bash
  php bin/magento module:disable VirtualTryOn_FashionAI
  php bin/magento cache:flush
  ```

## 24. Information Required From the Professor Before Integration
1. Exact **Magento 2 version** and **PHP version** on the target server.
2. Existing **Kids Wear Category ID(s)** in Magento.
3. Internal **HTTPS endpoint URL** and **Bearer token** where the Python AI service will be hosted.
4. Whether **GPU hardware** is available for optional PyTorch diffusion VTON weights.
5. Product attribute set IDs if custom attribute sets (beyond Default) are used in the catalogue.
