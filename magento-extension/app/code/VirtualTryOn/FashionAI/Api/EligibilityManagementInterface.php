<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api;

use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterface;

interface EligibilityManagementInterface
{
    /**
     * Check Virtual Try-On eligibility for a Magento product.
     *
     * @param int $productId
     * @return EligibilityResultInterface
     */
    public function getEligibility(int $productId): EligibilityResultInterface;
}
