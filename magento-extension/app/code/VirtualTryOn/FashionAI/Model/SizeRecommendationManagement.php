<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use VirtualTryOn\FashionAI\Api\Data\SizeRecommendationResultInterface;
use VirtualTryOn\FashionAI\Api\Data\SizeRecommendationResultInterfaceFactory;
use VirtualTryOn\FashionAI\Api\SizeRecommendationManagementInterface;

class SizeRecommendationManagement implements SizeRecommendationManagementInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly SizeRecommendationResultInterfaceFactory $resultFactory,
        private readonly AiClient $aiClient,
        private readonly Config $config
    ) {
    }

    public function recommendSize(
        int $productId,
        ?float $waistCm = null,
        ?float $chestCm = null,
        ?float $heightCm = null,
        ?float $weightKg = null
    ): SizeRecommendationResultInterface {
        /** @var SizeRecommendationResultInterface $result */
        $result = $this->resultFactory->create();

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return $result
                ->setSuccess(false)
                ->setErrorCode('PRODUCT_NOT_FOUND')
                ->setReason('Product was not found.');
        }

        $sizeChartRaw = (string)$product->getData('vto_size_chart');
        $sizeChart = null;
        if ($sizeChartRaw !== '') {
            $decoded = json_decode($sizeChartRaw, true);
            if (is_array($decoded)) {
                $sizeChart = $decoded;
            }
        }

        $response = $this->aiClient->post('/internal/size/recommend', [
            'product_id' => $productId,
            'sku' => (string)$product->getSku(),
            'garment_category' => (string)$product->getData('vto_garment_category'),
            'classification' => (string)$product->getData('vto_classification'),
            'size_chart' => $sizeChart,
            'enable_fallback' => $this->config->isSizeFallbackEnabled(),
            'measurements' => [
                'waist_cm' => $waistCm,
                'chest_cm' => $chestCm,
                'height_cm' => $heightCm,
                'weight_kg' => $weightKg,
            ],
        ]);

        if (!($response['success'] ?? false)) {
            return $result
                ->setSuccess(false)
                ->setErrorCode((string)($response['error_code'] ?? 'SIZE_DATA_INSUFFICIENT'))
                ->setReason((string)($response['message'] ?? 'Insufficient measurement data for size recommendation.'));
        }

        $comparison = $response['measurement_comparison'] ?? null;

        return $result
            ->setSuccess(true)
            ->setRecommendedSize((string)($response['recommended_size'] ?? ''))
            ->setReason((string)($response['reason'] ?? ''))
            ->setIsEstimate((bool)($response['is_estimate'] ?? false))
            ->setConfidence(isset($response['confidence']) ? (float)$response['confidence'] : null)
            ->setMeasurementComparisonJson($comparison !== null ? json_encode($comparison) : null);
    }
}
