<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api\Data;

/**
 * Size recommendation result contract.
 */
interface SizeRecommendationResultInterface
{
    /**
     * @return bool
     */
    public function getSuccess(): bool;

    /**
     * @param bool $success
     * @return $this
     */
    public function setSuccess(bool $success): self;

    /**
     * @return string|null
     */
    public function getRecommendedSize(): ?string;

    /**
     * @param string|null $recommendedSize
     * @return $this
     */
    public function setRecommendedSize(?string $recommendedSize): self;

    /**
     * @return string
     */
    public function getReason(): string;

    /**
     * @param string $reason
     * @return $this
     */
    public function setReason(string $reason): self;

    /**
     * @return bool
     */
    public function getIsEstimate(): bool;

    /**
     * @param bool $isEstimate
     * @return $this
     */
    public function setIsEstimate(bool $isEstimate): self;

    /**
     * @return float|null
     */
    public function getConfidence(): ?float;

    /**
     * @param float|null $confidence
     * @return $this
     */
    public function setConfidence(?float $confidence): self;

    /**
     * @return string|null
     */
    public function getMeasurementComparisonJson(): ?string;

    /**
     * @param string|null $json
     * @return $this
     */
    public function setMeasurementComparisonJson(?string $json): self;

    /**
     * @return string|null
     */
    public function getErrorCode(): ?string;

    /**
     * @param string|null $errorCode
     * @return $this
     */
    public function setErrorCode(?string $errorCode): self;
}
