<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api\Data;

/**
 * Result of customer multi-view photograph upload and validation.
 */
interface CustomerImageResultInterface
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
    public function getSessionToken(): ?string;

    /**
     * @param string|null $sessionToken
     * @return $this
     */
    public function setSessionToken(?string $sessionToken): self;

    /**
     * @return string[]
     */
    public function getValidatedViews(): array;

    /**
     * @param string[] $validatedViews
     * @return $this
     */
    public function setValidatedViews(array $validatedViews): self;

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
