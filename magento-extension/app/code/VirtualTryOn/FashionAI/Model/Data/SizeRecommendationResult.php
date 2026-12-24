<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Data;

use VirtualTryOn\FashionAI\Api\Data\SizeRecommendationResultInterface;

class SizeRecommendationResult implements SizeRecommendationResultInterface
{
    private bool $success = false;
    private ?string $recommendedSize = null;
    private string $reason = '';
    private bool $isEstimate = false;
    private ?float $confidence = null;
    private ?string $measurementComparisonJson = null;
    private ?string $errorCode = null;

    public function getSuccess(): bool { return $this->success; }
    public function setSuccess(bool $success): self { $this->success = $success; return $this; }

    public function getRecommendedSize(): ?string { return $this->recommendedSize; }
    public function setRecommendedSize(?string $recommendedSize): self { $this->recommendedSize = $recommendedSize; return $this; }

    public function getReason(): string { return $this->reason; }
    public function setReason(string $reason): self { $this->reason = $reason; return $this; }

    public function getIsEstimate(): bool { return $this->isEstimate; }
    public function setIsEstimate(bool $isEstimate): self { $this->isEstimate = $isEstimate; return $this; }

    public function getConfidence(): ?float { return $this->confidence; }
    public function setConfidence(?float $confidence): self { $this->confidence = $confidence; return $this; }

    public function getMeasurementComparisonJson(): ?string { return $this->measurementComparisonJson; }
    public function setMeasurementComparisonJson(?string $json): self { $this->measurementComparisonJson = $json; return $this; }

    public function getErrorCode(): ?string { return $this->errorCode; }
    public function setErrorCode(?string $errorCode): self { $this->errorCode = $errorCode; return $this; }
}
