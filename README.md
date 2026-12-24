# Virtual Try-On — Intelligence Meets Style

**Magento 2 / Adobe Commerce Virtual Try-On Widget & Python AI Service**

Virtual Try-On is an installable Magento 2 extension (`VirtualTryOn_FashionAI`) paired with an authenticated Python FastAPI AI service. It adds a responsive, customer-facing **Try On with Virtual Try-On** widget directly inside existing Magento 2 product detail pages without creating a standalone storefront or duplicating the Magento product catalogue.

## Repository Structure

- `magento-extension/app/code/Virtual Try-On/FashionAI/` — Installable Magento 2.4.x extension (Service Contracts, REST APIs, EAV attributes, Admin UI, Storefront Widget, PHPUnit tests)
- `ai-service/` — Python FastAPI AI service (image validation, folded garment detection, gender/kids/accessory compatibility engine, size recommendation, catalogue ranking, async virtual try-on, pytest suite)
- [Magento Integration and Workflow.md](./Magento%20Integration%20and%20Workflow.md) — Deployment, installation, configuration, APIs, and professor integration checklist
- [Workflow README.md](./Workflow%20README.md) — Internal code workflow and Mermaid architecture diagrams

## Quick Verification (Python AI Service)

```bash
cd ai-service
python -m venv .venv
.venv/Scripts/activate
pip install -r requirements.txt
pytest -v
uvicorn main:app --host 127.0.0.1 --port 8443
```
