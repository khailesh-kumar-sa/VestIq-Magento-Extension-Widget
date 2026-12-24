<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api;

interface RecommendationManagementInterface
{
    /**
     * Recommend compatible products from the Magento catalogue.
     *
     * @param string $modelCategory
     * @param string|null $occasion
     * @param string|null $theme
     * @param string|null $colorPreference
     * @param string|null $stylePreference
     * @param string|null $sizePreference
     * @param string|null $productCategory
     * @param string|null $sessionToken
     * @return mixed[]
     */
    public function recommend(
        string $modelCategory,
        ?string $occasion = null,
        ?string $theme = null,
        ?string $colorPreference = null,
        ?string $stylePreference = null,
        ?string $sizePreference = null,
        ?string $productCategory = null,
        ?string $sessionToken = null
    ): array;
}
