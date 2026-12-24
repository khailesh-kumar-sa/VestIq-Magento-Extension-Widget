<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Plugin;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Message\ManagerInterface;
use VirtualTryOn\FashionAI\Model\ProductView\ImageValidator;

class ProductSavePlugin
{
    public function __construct(
        private readonly ImageValidator $imageValidator,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function afterSave(
        ProductRepositoryInterface $subject,
        ProductInterface $result
    ): ProductInterface {
        $tryonEnabled = (bool)$result->getData('vto_tryon_required');
        if (!$tryonEnabled) {
            return $result;
        }

        $validation = $this->imageValidator->validateAndSyncProductViews($result);

        if (!empty($validation['missing'])) {
            $this->messageManager->addWarningMessage(
                __(
                    'Virtual Try-On is enabled, but the product remains INELIGIBLE until all 4 views are uploaded. Missing: %1',
                    implode(', ', $validation['missing'])
                )
            );
        }

        if (!empty($validation['invalid'])) {
            $details = [];
            foreach ($validation['invalid'] as $view => $errCode) {
                $details[] = $view . ' (' . $errCode . ')';
            }
            $this->messageManager->addErrorMessage(
                __(
                    'Virtual Try-On product view validation failed. Product remains INELIGIBLE: %1',
                    implode(', ', $details)
                )
            );
        }

        return $result;
    }
}
