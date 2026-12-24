<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api\Data;

/**
 * Product virtual try-on eligibility result contract.
 */
interface EligibilityResultInterface
{
    public const REASON_TRYON_NOT_ENABLED = 'TRYON_NOT_ENABLED';
    public const REASON_IMAGES_MISSING = 'PRODUCT_VIEW_IMAGES_MISSING';
    public const REASON_IMAGE_INVALID = 'PRODUCT_VIEW_IMAGE_INVALID';
    public const REASON_CLASSIFICATION_MISSING = 'PRODUCT_CLASSIFICATION_MISSING';
    public const REASON_PRODUCT_NOT_AVAILABLE = 'PRODUCT_NOT_AVAILABLE';

    /**
     * @return int
     */
    public function getProductId(): int;

    /**
     * @param int $productId
     * @return $this
     */
    public function setProductId(int $productId): self;

    /**
     * @return string
     */
    public function getSku(): string;

    /**
     * @param string $sku
     * @return $this
     */
    public function setSku(string $sku): self;

    /**
     * @return bool
     */
    public function getTryonEnabled(): bool;

    /**
     * @param bool $tryonEnabled
     * @return $this
     */
    public function setTryonEnabled(bool $tryonEnabled): self;

    /**
     * @return bool
     */
    public function getEligible(): bool;

    /**
     * @param bool $eligible
     * @return $this
     */
    public function setEligible(bool $eligible): self;

    /**
     * @return string|null
     */
    public function getReasonCode(): ?string;

    /**
     * @param string|null $reasonCode
     * @return $this
     */
    public function setReasonCode(?string $reasonCode): self;

    /**
     * @return string
     */
    public function getMessage(): string;

    /**
     * @param string $message
     * @return $this
     */
    public function setMessage(string $message): self;

    /**
     * @return string|null
     */
    public function getClassification(): ?string;

    /**
     * @param string|null $classification
     * @return $this
     */
    public function setClassification(?string $classification): self;

    /**
     * @return string|null
     */
    public function getGarmentCategory(): ?string;

    /**
     * @param string|null $garmentCategory
     * @return $this
     */
    public function setGarmentCategory(?string $garmentCategory): self;

    /**
     * @return string[]
     */
    public function getMissingViews(): array;

    /**
     * @param string[] $missingViews
     * @return $this
     */
    public function setMissingViews(array $missingViews): self;

    /**
     * @return string[]
     */
    public function getInvalidViews(): array;

    /**
     * @param string[] $invalidViews
     * @return $this
     */
    public function setInvalidViews(array $invalidViews): self;

    /**
     * @return string[]
     */
    public function getAvailableSizes(): array;

    /**
     * @param string[] $availableSizes
     * @return $this
     */
    public function setAvailableSizes(array $availableSizes): self;
}
