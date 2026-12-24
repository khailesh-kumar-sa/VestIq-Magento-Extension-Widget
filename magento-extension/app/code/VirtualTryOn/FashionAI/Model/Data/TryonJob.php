<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Data;

use VirtualTryOn\FashionAI\Api\Data\TryonJobInterface;

class TryonJob implements TryonJobInterface
{
    private bool $success = false;
    private ?string $jobId = null;
    private string $status = self::STATUS_PENDING;
    private int $progressPercent = 0;
    private ?string $errorCode = null;
    private string $message = '';

    public function getSuccess(): bool { return $this->success; }
    public function setSuccess(bool $success): self { $this->success = $success; return $this; }

    public function getJobId(): ?string { return $this->jobId; }
    public function setJobId(?string $jobId): self { $this->jobId = $jobId; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }

    public function getProgressPercent(): int { return $this->progressPercent; }
    public function setProgressPercent(int $progressPercent): self { $this->progressPercent = $progressPercent; return $this; }

    public function getErrorCode(): ?string { return $this->errorCode; }
    public function setErrorCode(?string $errorCode): self { $this->errorCode = $errorCode; return $this; }

    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): self { $this->message = $message; return $this; }
}
