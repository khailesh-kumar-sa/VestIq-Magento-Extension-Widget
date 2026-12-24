<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const XML_PATH_ENABLED = 'virtual_tryon/general/enabled';
    private const XML_PATH_MAX_SIZE_MB = 'virtual_tryon/general/max_image_size_mb';
    private const XML_PATH_ALLOWED_FORMATS = 'virtual_tryon/general/allowed_formats';
    private const XML_PATH_RETENTION_HOURS = 'virtual_tryon/general/retention_hours';
    private const XML_PATH_REQUIRE_CONSENT = 'virtual_tryon/general/require_explicit_consent';
    private const XML_PATH_AI_BASE_URL = 'virtual_tryon/ai_service/base_url';
    private const XML_PATH_AI_TOKEN = 'virtual_tryon/ai_service/api_token';
    private const XML_PATH_AI_TIMEOUT = 'virtual_tryon/ai_service/timeout_seconds';
    private const XML_PATH_VERIFY_SSL = 'virtual_tryon/ai_service/verify_ssl';
    private const XML_PATH_FOLDED_DETECTION = 'virtual_tryon/processing/enable_folded_detection';
    private const XML_PATH_VIEW_MISMATCH = 'virtual_tryon/processing/enable_view_mismatch_detection';
    private const XML_PATH_SIZE_FALLBACK = 'virtual_tryon/processing/enable_size_fallback';
    private const XML_PATH_KIDS_CATEGORIES = 'virtual_tryon/category_mapping/kids_category_ids';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getMaxImageSizeMb(): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_MAX_SIZE_MB));
    }

    /**
     * @return string[]
     */
    public function getAllowedFormats(): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_PATH_ALLOWED_FORMATS);
        $parts = array_filter(array_map('trim', explode(',', strtolower($raw))));
        return $parts ?: ['jpg', 'jpeg', 'png', 'webp'];
    }

    public function getRetentionHours(): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_RETENTION_HOURS));
    }

    public function isExplicitConsentRequired(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_REQUIRE_CONSENT, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getAiServiceBaseUrl(): string
    {
        return rtrim((string)$this->scopeConfig->getValue(self::XML_PATH_AI_BASE_URL), '/');
    }

    public function getAiServiceToken(): string
    {
        $encrypted = (string)$this->scopeConfig->getValue(self::XML_PATH_AI_TOKEN);
        if ($encrypted === '') {
            return '';
        }
        return $this->encryptor->decrypt($encrypted);
    }

    public function getAiTimeoutSeconds(): int
    {
        return max(5, (int)$this->scopeConfig->getValue(self::XML_PATH_AI_TIMEOUT));
    }

    public function shouldVerifySsl(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_VERIFY_SSL);
    }

    public function isFoldedDetectionEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_FOLDED_DETECTION);
    }

    public function isViewMismatchDetectionEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_VIEW_MISMATCH);
    }

    public function isSizeFallbackEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SIZE_FALLBACK);
    }

    /**
     * @return int[]
     */
    public function getKidsCategoryIds(): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_PATH_KIDS_CATEGORIES);
        if (trim($raw) === '') {
            return [];
        }
        return array_values(array_filter(array_map('intval', explode(',', $raw)), fn(int $id) => $id > 0));
    }
}
