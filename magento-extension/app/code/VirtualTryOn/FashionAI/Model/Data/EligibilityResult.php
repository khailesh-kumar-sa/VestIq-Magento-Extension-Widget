<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Data;

use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterface;

class EligibilityResult implements EligibilityResultInterface
{
    private int $productId = 0;
    private string $sku = '';
    private bool $tryonEnabled = false;
    private bool $eligible = false;
    private ?string $reasonCode = null;
    private string $message = '';
    private ?string $classification = null;
    private ?string $garmentCategory = null;
    private array $missingViews = [];
    private array $invalidViews = [];
    private array $availableSizes = [];

    public function getProductId(): int { return $this->productId; }
    public function setProductId(int $productId): self { $this->productId = $productId; return $this; }

    public function getSku(): string { return $this->sku; }
    public function setSku(string $sku): self { $this->sku = $sku; return $this; }

    public function getTryonEnabled(): bool { return $this->tryonEnabled; }
    public function setTryonEnabled(bool $tryonEnabled): self { $this->tryonEnabled = $tryonEnabled; return $this; }

    public function getEligible(): bool { return $this->eligible; }
    public function setEligible(bool $eligible): self { $this->eligible = $eligible; return $this; }

    public function getReasonCode(): ?string { return $this->reasonCode; }
    public function setReasonCode(?string $reasonCode): self { $this->reasonCode = $reasonCode; return $this; }

    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): self { $this->message = $message; return $this; }

    public function getClassification(): ?string { return $this->classification; }
    public function setClassification(?string $classification): self { $this->classification = $classification; return $this; }

    public function getGarmentCategory(): ?string { return $this->garmentCategory; }
    public function setGarmentCategory(?string $garmentCategory): self { $this->garmentCategory = $garmentCategory; return $this; }

    public function getMissingViews(): array { return $this->missingViews; }
    public function setMissingViews(array $missingViews): self { $this->missingViews = $missingViews; return $this; }

    public function getInvalidViews(): array { return $this->invalidViews; }
    public function setInvalidViews(array $invalidViews): self { $this->invalidViews = $invalidViews; return $this; }

    public function getAvailableSizes(): array { return $this->availableSizes; }
    public function setAvailableSizes(array $availableSizes): self { $this->availableSizes = $availableSizes; return $this; }
}
