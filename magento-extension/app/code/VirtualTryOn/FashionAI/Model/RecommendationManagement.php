<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Api\SearchCriteriaBuilder;
use VirtualTryOn\FashionAI\Api\EligibilityManagementInterface;
use VirtualTryOn\FashionAI\Api\RecommendationManagementInterface;

class RecommendationManagement implements RecommendationManagementInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly EligibilityManagementInterface $eligibilityManagement,
        private readonly CatalogueInference $catalogueInference,
        private readonly AiClient $aiClient,
        private readonly Config $config
    ) {
    }

    public function recommend(
        string $modelCategory,
        ?string $occasion = null,
        ?string $theme = null,
        ?string $colorPreference = null,
        ?string $stylePreference = null,
        ?string $sizePreference = null,
        ?string $productCategory = null,
        ?string $sessionToken = null
    ): array {
        if (!$this->config->isEnabled()) {
            return [
                'success' => false,
                'error_code' => 'AI_SERVICE_UNAVAILABLE',
                'message' => 'Virtual Try-On is currently disabled.',
                'recommendations' => [],
            ];
        }

        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('status', Status::STATUS_ENABLED)
            ->setPageSize(200)
            ->create();

        $productList = $this->productRepository->getList($searchCriteria);
        $catalogueItems = [];

        foreach ($productList->getItems() as $product) {
            $productId = (int)$product->getId();
            $classification = $this->catalogueInference->inferClassification($product);
            $garmentCategory = $this->catalogueInference->inferGarmentCategory($product);
            $colors = $this->catalogueInference->extractProductColors($product);
            $sizes = $this->catalogueInference->extractProductSizes($product);
            $eligibility = $this->eligibilityManagement->getEligibility($productId);

            $catalogueItems[] = [
                'product_id' => $productId,
                'sku' => (string)$product->getSku(),
                'name' => (string)$product->getName(),
                'description' => strip_tags((string)$product->getData('short_description') ?: (string)$product->getData('description')),
                'price' => (float)$product->getPrice(),
                'url' => (string)$product->getProductUrl(),
                'classification' => $classification,
                'garment_category' => $garmentCategory,
                'color' => implode(', ', $colors),
                'colors' => $colors,
                'tryon_eligible' => $eligibility->getEligible(),
                'available_sizes' => $sizes,
            ];
        }

        $response = $this->aiClient->post('/internal/recommendations', [
            'model_category' => strtoupper(trim($modelCategory)),
            'occasion' => $occasion,
            'theme' => $theme,
            'color_preference' => $colorPreference,
            'style_preference' => $stylePreference,
            'size_preference' => $sizePreference,
            'product_category' => $productCategory,
            'session_token' => $sessionToken,
            'catalogue' => $catalogueItems,
        ]);

        if (!($response['success'] ?? false)) {
            return [
                'success' => false,
                'error_code' => (string)($response['error_code'] ?? 'AI_SERVICE_UNAVAILABLE'),
                'message' => (string)($response['message'] ?? 'Unable to generate recommendations.'),
                'recommendations' => [],
            ];
        }

        return $response;
    }
}
