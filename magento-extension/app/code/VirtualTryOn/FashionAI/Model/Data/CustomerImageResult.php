<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Data;

use VirtualTryOn\FashionAI\Api\Data\CustomerImageResultInterface;

class CustomerImageResult implements CustomerImageResultInterface
{
    private bool $success = false;
    private ?string $sessionToken = null;
    private array $validatedViews = [];
    private ?string $errorCode = null;
    private string $message = '';

    public function getSuccess(): bool { return $this->success; }
    public function setSuccess(bool $success): self { $this->success = $success; return $this; }

    public function getSessionToken(): ?string { return $this->sessionToken; }
    public function setSessionToken(?string $sessionToken): self { $this->sessionToken = $sessionToken; return $this; }

    public function getValidatedViews(): array { return $this->validatedViews; }
    public function setValidatedViews(array $validatedViews): self { $this->validatedViews = $validatedViews; return $this; }

    public function getErrorCode(): ?string { return $this->errorCode; }
    public function setErrorCode(?string $errorCode): self { $this->errorCode = $errorCode; return $this; }

    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): self { $this->message = $message; return $this; }
}
