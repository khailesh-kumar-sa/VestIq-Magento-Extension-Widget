<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api;

interface CatalogueFilterManagementInterface
{
    /**
     * Dynamically retrieve available colours, sizes, and categories from the Magento storefront catalogue.
     *
     * @return mixed[]
     */
    public function getFilters(): array;
}
