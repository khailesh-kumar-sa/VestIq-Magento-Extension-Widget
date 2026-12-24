<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api\Data;

/**
 * Virtual try-on generated result contract.
 */
interface TryonResultInterface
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
     * @return string
     */
    public function getJobId(): string;

    /**
     * @param string $jobId
     * @return $this
     */
    public function setJobId(string $jobId): self;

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
     * @return string|null
     */
    public function getResultImageBase64(): ?string;

    /**
     * @param string|null $imageBase64
     * @return $this
     */
    public function setResultImageBase64(?string $imageBase64): self;

    /**
     * @return string|null
     */
    public function getMultiViewLimitationNote(): ?string;

    /**
     * @param string|null $note
     * @return $this
     */
    public function setMultiViewLimitationNote(?string $note): self;

    /**
     * @return string|null
     */
    public function getProviderUsed(): ?string;

    /**
     * @param string|null $providerUsed
     * @return $this
     */
    public function setProviderUsed(?string $providerUsed): self;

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
