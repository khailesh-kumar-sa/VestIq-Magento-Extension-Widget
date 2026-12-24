<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api\Data;

/**
 * Virtual try-on asynchronous job status contract.
 */
interface TryonJobInterface
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED = 'FAILED';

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
    public function getJobId(): ?string;

    /**
     * @param string|null $jobId
     * @return $this
     */
    public function setJobId(?string $jobId): self;

    /**
     * @return string
     */
    public function getStatus(): string;

    /**
     * @param string $status
     * @return $this
     */
    public function setStatus(string $status): self;

    /**
     * @return int
     */
    public function getProgressPercent(): int;

    /**
     * @param int $progressPercent
     * @return $this
     */
    public function setProgressPercent(int $progressPercent): self;

    /**
     * @return string|null
     */
    public function getErrorCode(): ?string;

    /**
     * @param string|null $errorCode
     * @return $this
     */
    public function setErrorCode(?string $errorCode): self;

    /**
     * @return string
     */
    public function getMessage(): string;

    /**
     * @param string $message
     * @return $this
     */
    public function setMessage(string $message): self;
}
