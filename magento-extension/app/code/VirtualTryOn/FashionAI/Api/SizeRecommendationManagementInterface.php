<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api;

use VirtualTryOn\FashionAI\Api\Data\SizeRecommendationResultInterface;

interface SizeRecommendationManagementInterface
{
    /**
     * Recommend garment size using Magento product size chart and customer measurements.
     *
     * @param int $productId
     * @param float|null $waistCm
     * @param float|null $chestCm
     * @param float|null $heightCm
     * @param float|null $weightKg
     * @return SizeRecommendationResultInterface
     */
    public function recommendSize(
        int $productId,
        ?float $waistCm = null,
        ?float $chestCm = null,
        ?float $heightCm = null,
        ?float $weightKg = null
    ): SizeRecommendationResultInterface;
}
