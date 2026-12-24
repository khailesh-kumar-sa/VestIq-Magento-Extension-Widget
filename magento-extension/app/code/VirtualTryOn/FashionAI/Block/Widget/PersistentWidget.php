<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Block\Widget;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use VirtualTryOn\FashionAI\Api\EligibilityManagementInterface;
use VirtualTryOn\FashionAI\Model\Config;

class PersistentWidget extends Template
{
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly EligibilityManagementInterface $eligibilityManagement,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    public function getConfigJson(): string
    {
        $product = $this->registry->registry('current_product');
        $isProductPage = $product instanceof ProductInterface;
        $eligible = false;

        if ($isProductPage) {
            $eligibility = $this->eligibilityManagement->getEligibility((int)$product->getId());
            $eligible = $eligibility->getEligible();
        }

        return (string)json_encode([
            'enabled' => $this->isModuleEnabled(),
            'isProductPage' => $isProductPage,
            'productEligible' => $eligible,
            'apiBase' => rtrim($this->getUrl('rest/V1/virtual-tryon'), '/'),
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    }
}
