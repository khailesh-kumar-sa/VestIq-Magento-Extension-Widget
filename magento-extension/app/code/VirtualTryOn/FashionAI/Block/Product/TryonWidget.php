<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Block\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterface;
use VirtualTryOn\FashionAI\Api\EligibilityManagementInterface;
use VirtualTryOn\FashionAI\Model\Config;

class TryonWidget extends Template
{
    private ?EligibilityResultInterface $eligibilityResult = null;

    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly EligibilityManagementInterface $eligibilityManagement,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getProduct(): ?ProductInterface
    {
        $product = $this->registry->registry('current_product');
        if ($product instanceof ProductInterface) {
            return $product;
        }
        $id = (int)$this->getRequest()->getParam('id');
        if ($id > 0) {
            try {
                return $this->productRepository->getById($id);
            } catch (\Throwable) {
                return null;
            }
        }
        return null;
    }

    public function getEligibility(): ?EligibilityResultInterface
    {
        if ($this->eligibilityResult !== null) {
            return $this->eligibilityResult;
        }
        $product = $this->getProduct();
        if (!$product) {
            return null;
        }
        $this->eligibilityResult = $this->eligibilityManagement->getEligibility((int)$product->getId());
        return $this->eligibilityResult;
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    public function getWidgetConfigJson(): string
    {
        $product = $this->getProduct();
        $eligibility = $this->getEligibility();

        $payload = [
            'productId' => $product ? (int)$product->getId() : 0,
            'productName' => $product ? (string)$product->getName() : '',
            'sku' => $product ? (string)$product->getSku() : '',
            'eligible' => $eligibility ? $eligibility->getEligible() : false,
            'tryonEnabled' => $eligibility ? $eligibility->getTryonEnabled() : false,
            'reasonCode' => $eligibility ? $eligibility->getReasonCode() : null,
            'message' => $eligibility ? $eligibility->getMessage() : '',
            'classification' => $eligibility ? $eligibility->getClassification() : null,
            'garmentCategory' => $eligibility ? $eligibility->getGarmentCategory() : null,
            'availableSizes' => $eligibility ? $eligibility->getAvailableSizes() : [],
            'requireConsent' => $this->config->isExplicitConsentRequired(),
            'maxImageSizeMb' => $this->config->getMaxImageSizeMb(),
            'allowedFormats' => $this->config->getAllowedFormats(),
            'apiBase' => rtrim($this->getUrl('rest/V1/virtual-tryon'), '/'),
        ];

        return (string)json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    }
}
