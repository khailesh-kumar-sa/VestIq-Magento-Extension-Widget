<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use VirtualTryOn\FashionAI\Api\Data\TryonJobInterface;
use VirtualTryOn\FashionAI\Api\Data\TryonJobInterfaceFactory;
use VirtualTryOn\FashionAI\Api\Data\TryonResultInterface;
use VirtualTryOn\FashionAI\Api\Data\TryonResultInterfaceFactory;
use VirtualTryOn\FashionAI\Api\EligibilityManagementInterface;
use VirtualTryOn\FashionAI\Api\TryonManagementInterface;
use VirtualTryOn\FashionAI\Model\ProductView\ImageValidator;

class TryonManagement implements TryonManagementInterface
{
    public function __construct(
        private readonly EligibilityManagementInterface $eligibilityManagement,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ImageValidator $imageValidator,
        private readonly TryonJobInterfaceFactory $jobFactory,
        private readonly TryonResultInterfaceFactory $resultFactory,
        private readonly ResourceConnection $resourceConnection,
        private readonly AiClient $aiClient,
        private readonly Config $config
    ) {
    }

    public function startTryon(
        int $productId,
        string $sessionToken,
        string $modelCategory,
        ?string $selectedSize = null
    ): TryonJobInterface {
        /** @var TryonJobInterface $job */
        $job = $this->jobFactory->create();

        // Always re-verify full eligibility on backend
        $eligibility = $this->eligibilityManagement->getEligibility($productId);
        if (!$eligibility->getEligible()) {
            return $job
                ->setSuccess(false)
                ->setStatus(TryonJobInterface::STATUS_FAILED)
                ->setErrorCode($eligibility->getReasonCode() ?? 'TRYON_NOT_ENABLED')
                ->setMessage($eligibility->getMessage());
        }

        $productViews = $this->imageValidator->getEncodedProductViews($productId);
        if (count($productViews) < 4) {
            return $job
                ->setSuccess(false)
                ->setStatus(TryonJobInterface::STATUS_FAILED)
                ->setErrorCode('PRODUCT_VIEW_IMAGES_MISSING')
                ->setMessage('This product is not eligible for virtual try-on because all four product views have not been uploaded.');
        }

        $product = $this->productRepository->getById($productId);

        $response = $this->aiClient->post('/internal/tryon', [
            'product_id' => $productId,
            'sku' => (string)$product->getSku(),
            'product_name' => (string)$product->getName(),
            'classification' => $eligibility->getClassification(),
            'garment_category' => $eligibility->getGarmentCategory(),
            'model_category' => strtoupper(trim($modelCategory)),
            'selected_size' => $selectedSize,
            'session_token' => $sessionToken,
            'product_views' => $productViews,
            'other_highlight_note' => (string)$product->getData('vto_other_highlight_note'),
        ]);

        if (!($response['success'] ?? false)) {
            return $job
                ->setSuccess(false)
                ->setStatus(TryonJobInterface::STATUS_FAILED)
                ->setErrorCode((string)($response['error_code'] ?? 'TRYON_FAILED'))
                ->setMessage((string)($response['message'] ?? 'Virtual try-on could not be started.'));
        }

        $jobId = (string)($response['job_id'] ?? '');
        $status = (string)($response['status'] ?? TryonJobInterface::STATUS_PENDING);

        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('VTO_TRYON_JOBS');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + ($this->config->getRetentionHours() * 3600));

        $conn->insert($table, [
            'job_id' => $jobId,
            'product_id' => $productId,
            'customer_session_token' => $sessionToken,
            'model_category' => strtoupper(trim($modelCategory)),
            'selected_size' => $selectedSize,
            'status' => $status,
            'expires_at' => $expiresAt,
        ]);

        return $job
            ->setSuccess(true)
            ->setJobId($jobId)
            ->setStatus($status)
            ->setProgressPercent((int)($response['progress_percent'] ?? 10))
            ->setMessage((string)($response['message'] ?? 'Virtual try-on job queued.'));
    }

    public function getJobStatus(string $jobId): TryonJobInterface
    {
        /** @var TryonJobInterface $job */
        $job = $this->jobFactory->create();
        $job->setJobId($jobId);

        $response = $this->aiClient->get('/internal/jobs/' . rawurlencode($jobId));
        if (!($response['success'] ?? false) && empty($response['status'])) {
            return $job
                ->setSuccess(false)
                ->setStatus(TryonJobInterface::STATUS_FAILED)
                ->setErrorCode((string)($response['error_code'] ?? 'AI_SERVICE_UNAVAILABLE'))
                ->setMessage((string)($response['message'] ?? 'Unable to retrieve job status.'));
        }

        $status = (string)($response['status'] ?? TryonJobInterface::STATUS_PROCESSING);
        $this->updateJobStatus($jobId, $status, $response['error_code'] ?? null);

        return $job
            ->setSuccess((bool)($response['success'] ?? true))
            ->setStatus($status)
            ->setProgressPercent((int)($response['progress_percent'] ?? 0))
            ->setErrorCode(isset($response['error_code']) ? (string)$response['error_code'] : null)
            ->setMessage((string)($response['message'] ?? ''));
    }

    public function getJobResult(string $jobId): TryonResultInterface
    {
        /** @var TryonResultInterface $result */
        $result = $this->resultFactory->create();
        $result->setJobId($jobId);

        $response = $this->aiClient->get('/internal/jobs/' . rawurlencode($jobId) . '/result');
        if (!($response['success'] ?? false)) {
            return $result
                ->setSuccess(false)
                ->setStatus((string)($response['status'] ?? TryonJobInterface::STATUS_FAILED))
                ->setErrorCode((string)($response['error_code'] ?? 'TRYON_FAILED'))
                ->setMessage((string)($response['message'] ?? 'Virtual try-on result is not available.'));
        }

        $this->updateJobStatus($jobId, TryonJobInterface::STATUS_COMPLETED, null);

        return $result
            ->setSuccess(true)
            ->setStatus(TryonJobInterface::STATUS_COMPLETED)
            ->setResultImageBase64(isset($response['result_image_base64']) ? (string)$response['result_image_base64'] : null)
            ->setMultiViewLimitationNote(isset($response['multi_view_limitation_note']) ? (string)$response['multi_view_limitation_note'] : null)
            ->setProviderUsed(isset($response['provider_used']) ? (string)$response['provider_used'] : null)
            ->setMessage((string)($response['message'] ?? 'Virtual try-on completed.'));
    }

    private function updateJobStatus(string $jobId, string $status, ?string $errorCode): void
    {
        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('VTO_TRYON_JOBS');
        $conn->update(
            $table,
            ['status' => $status, 'error_code' => $errorCode],
            ['job_id = ?' => $jobId]
        );
    }
}
