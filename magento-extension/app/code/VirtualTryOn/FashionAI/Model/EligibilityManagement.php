<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Exception\NoSuchEntityException;
use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterface;
use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterfaceFactory;
use VirtualTryOn\FashionAI\Api\EligibilityManagementInterface;
use VirtualTryOn\FashionAI\Model\Attribute\Source\CompatibilityClassification;
use VirtualTryOn\FashionAI\Model\ProductView\ImageValidator;

class EligibilityManagement implements EligibilityManagementInterface
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly EligibilityResultInterfaceFactory $resultFactory,
        private readonly ImageValidator $imageValidator,
        private readonly Config $config,
        private readonly ?CatalogueInference $catalogueInference = null
    ) {
    }

    public function getEligibility(int $productId): EligibilityResultInterface
    {
        /** @var EligibilityResultInterface $result */
        $result = $this->resultFactory->create();
        $result->setProductId($productId);

        if (!$this->config->isEnabled()) {
            return $result
                ->setEligible(false)
                ->setTryonEnabled(false)
                ->setReasonCode(EligibilityResultInterface::REASON_PRODUCT_NOT_AVAILABLE)
                ->setMessage('Virtual Try-On is currently disabled.');
        }

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return $result
                ->setEligible(false)
                ->setTryonEnabled(false)
                ->setReasonCode('PRODUCT_NOT_FOUND')
                ->setMessage('Product was not found.');
        }

        $result->setSku((string)$product->getSku());

        if ((int)$product->getStatus() !== Status::STATUS_ENABLED) {
            return $result
                ->setEligible(false)
                ->setTryonEnabled(false)
                ->setReasonCode(EligibilityResultInterface::REASON_PRODUCT_NOT_AVAILABLE)
                ->setMessage('Product is not active.');
        }

        $tryonEnabled = (bool)$product->getData('vto_tryon_required');
        $result->setTryonEnabled($tryonEnabled);

        if (!$tryonEnabled) {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_TRYON_NOT_ENABLED)
                ->setMessage('Virtual try-on is not enabled for this product.');
        }

        $classification = (string)$product->getData('vto_classification');
        $kidsCategoryIds = $this->config->getKidsCategoryIds();
        $productCategoryIds = array_map('intval', (array)$product->getCategoryIds());

        if ($classification === '' && !empty(array_intersect($kidsCategoryIds, $productCategoryIds))) {
            $classification = CompatibilityClassification::KIDS_EXCLUSIVE;
        }

        if ($classification === '' && $this->catalogueInference !== null) {
            $classification = $this->catalogueInference->inferClassification($product);
        }

        if ($classification === '') {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_CLASSIFICATION_MISSING)
                ->setMessage('Product compatibility classification is missing.');
        }

        $garmentCategory = (string)$product->getData('vto_garment_category');
        if ($garmentCategory === '' && $this->catalogueInference !== null) {
            $garmentCategory = $this->catalogueInference->inferGarmentCategory($product);
        }
        $result->setClassification($classification);
        $result->setGarmentCategory($garmentCategory !== '' ? $garmentCategory : null);

        $views = $this->imageValidator->getProductViews($productId);
        $missingViews = [];
        $invalidViews = [];

        foreach (array_keys(ImageValidator::VIEW_ATTRIBUTES) as $viewType) {
            $record = $views[$viewType] ?? null;
            if (!$record || empty($record['image_path'])) {
                $missingViews[] = $viewType;
            } elseif (($record['validation_status'] ?? '') !== ImageValidator::STATUS_VALID) {
                $invalidViews[] = $viewType;
            }
        }

        $result->setMissingViews($missingViews);
        $result->setInvalidViews($invalidViews);

        if (!empty($missingViews)) {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_IMAGES_MISSING)
                ->setMessage('This product is not eligible for virtual try-on because all four product views have not been uploaded.');
        }

        if (!empty($invalidViews)) {
            return $result
                ->setEligible(false)
                ->setReasonCode(EligibilityResultInterface::REASON_IMAGE_INVALID)
                ->setMessage('One or more product view images failed validation.');
        }

        $result->setAvailableSizes($this->resolveAvailableSizes($product));
        $result->setEligible(true);
        $result->setMessage('Product is eligible for Virtual Try-On.');

        return $result;
    }

    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return string[]
     */
    private function resolveAvailableSizes(\Magento\Catalog\Api\Data\ProductInterface $product): array
    {
        if ($this->catalogueInference !== null) {
            return $this->catalogueInference->extractProductSizes($product);
        }
        $chartJson = (string)$product->getData('vto_size_chart');
        if ($chartJson !== '') {
            $decoded = json_decode($chartJson, true);
            if (is_array($decoded) && !empty($decoded)) {
                return array_keys($decoded);
            }
        }
        return ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
    }
}
