<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Data;

use VirtualTryOn\FashionAI\Api\Data\TryonResultInterface;

class TryonResult implements TryonResultInterface
{
    private bool $success = false;
    private string $jobId = '';
    private string $status = '';
    private ?string $resultImageBase64 = null;
    private ?string $multiViewLimitationNote = null;
    private ?string $providerUsed = null;
    private ?string $errorCode = null;
    private string $message = '';

    public function getSuccess(): bool { return $this->success; }
    public function setSuccess(bool $success): self { $this->success = $success; return $this; }

    public function getJobId(): string { return $this->jobId; }
    public function setJobId(string $jobId): self { $this->jobId = $jobId; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }

    public function getResultImageBase64(): ?string { return $this->resultImageBase64; }
    public function setResultImageBase64(?string $imageBase64): self { $this->resultImageBase64 = $imageBase64; return $this; }

    public function getMultiViewLimitationNote(): ?string { return $this->multiViewLimitationNote; }
    public function setMultiViewLimitationNote(?string $note): self { $this->multiViewLimitationNote = $note; return $this; }

    public function getProviderUsed(): ?string { return $this->providerUsed; }
    public function setProviderUsed(?string $providerUsed): self { $this->providerUsed = $providerUsed; return $this; }

    public function getErrorCode(): ?string { return $this->errorCode; }
    public function setErrorCode(?string $errorCode): self { $this->errorCode = $errorCode; return $this; }

    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): self { $this->message = $message; return $this; }
}
