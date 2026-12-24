<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use VirtualTryOn\FashionAI\Api\CustomerImageManagementInterface;
use VirtualTryOn\FashionAI\Api\Data\CustomerImageResultInterface;
use VirtualTryOn\FashionAI\Api\Data\CustomerImageResultInterfaceFactory;

class CustomerImageManagement implements CustomerImageManagementInterface
{
    public function __construct(
        private readonly CustomerImageResultInterfaceFactory $resultFactory,
        private readonly AiClient $aiClient,
        private readonly Config $config
    ) {
    }

    public function uploadImages(
        bool $consentAccepted,
        string $modelCategory,
        string $frontImageBase64,
        string $backImageBase64,
        string $side1ImageBase64,
        string $side2ImageBase64
    ): CustomerImageResultInterface {
        /** @var CustomerImageResultInterface $result */
        $result = $this->resultFactory->create();

        if (!$this->config->isEnabled()) {
            return $result
                ->setSuccess(false)
                ->setErrorCode('AI_SERVICE_UNAVAILABLE')
                ->setMessage('Virtual Try-On is currently disabled.');
        }

        if ($this->config->isExplicitConsentRequired() && !$consentAccepted) {
            return $result
                ->setSuccess(false)
                ->setErrorCode('INVALID_IMAGE')
                ->setMessage('Explicit customer consent is required before uploading photographs.');
        }

        $response = $this->aiClient->post('/internal/customer-images', [
            'model_category' => strtoupper(trim($modelCategory)),
            'retention_hours' => $this->config->getRetentionHours(),
            'max_image_size_mb' => $this->config->getMaxImageSizeMb(),
            'enable_view_mismatch_detection' => $this->config->isViewMismatchDetectionEnabled(),
            'views' => [
                'FRONT' => $frontImageBase64,
                'BACK' => $backImageBase64,
                'SIDE_1' => $side1ImageBase64,
                'SIDE_2' => $side2ImageBase64,
            ],
        ]);

        if (!($response['success'] ?? false)) {
            return $result
                ->setSuccess(false)
                ->setErrorCode((string)($response['error_code'] ?? 'INVALID_IMAGE'))
                ->setMessage((string)($response['message'] ?? 'Customer photograph validation failed.'));
        }

        return $result
            ->setSuccess(true)
            ->setSessionToken((string)($response['session_token'] ?? ''))
            ->setValidatedViews((array)($response['validated_views'] ?? ['FRONT', 'BACK', 'SIDE_1', 'SIDE_2']))
            ->setMessage((string)($response['message'] ?? 'Customer photographs validated successfully.'));
    }
}
