<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use VirtualTryOn\FashionAI\Api\CatalogueFilterManagementInterface;

class CatalogueFilterManagement implements CatalogueFilterManagementInterface
{
    public function __construct(
        private readonly CatalogueInference $catalogueInference,
        private readonly Config $config
    ) {
    }

    public function getFilters(): array
    {
        if (!$this->config->isEnabled()) {
            return [
                'success' => false,
                'colors' => [],
                'sizes' => [],
                'categories' => [],
            ];
        }

        $filters = $this->catalogueInference->getDynamicCatalogueFilters();
        return [
            'success' => true,
            'colors' => $filters['colors'],
            'sizes' => $filters['sizes'],
            'categories' => $filters['categories'],
        ];
    }
}
