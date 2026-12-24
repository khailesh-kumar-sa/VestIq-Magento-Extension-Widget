<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api;

use VirtualTryOn\FashionAI\Api\Data\CustomerImageResultInterface;

interface CustomerImageManagementInterface
{
    /**
     * Validate and securely store customer multi-view photographs.
     *
     * @param bool $consentAccepted
     * @param string $modelCategory
     * @param string $frontImageBase64
     * @param string $backImageBase64
     * @param string $side1ImageBase64
     * @param string $side2ImageBase64
     * @return CustomerImageResultInterface
     */
    public function uploadImages(
        bool $consentAccepted,
        string $modelCategory,
        string $frontImageBase64,
        string $backImageBase64,
        string $side1ImageBase64,
        string $side2ImageBase64
    ): CustomerImageResultInterface;
}
