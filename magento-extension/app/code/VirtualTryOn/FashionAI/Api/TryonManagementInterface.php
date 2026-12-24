<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Api;

use VirtualTryOn\FashionAI\Api\Data\TryonJobInterface;
use VirtualTryOn\FashionAI\Api\Data\TryonResultInterface;

interface TryonManagementInterface
{
    /**
     * Initiate an asynchronous virtual try-on job after full server-side verification.
     *
     * @param int $productId
     * @param string $sessionToken
     * @param string $modelCategory
     * @param string|null $selectedSize
     * @return TryonJobInterface
     */
    public function startTryon(
        int $productId,
        string $sessionToken,
        string $modelCategory,
        ?string $selectedSize = null
    ): TryonJobInterface;

    /**
     * Retrieve status of an asynchronous virtual try-on job.
     *
     * @param string $jobId
     * @return TryonJobInterface
     */
    public function getJobStatus(string $jobId): TryonJobInterface;

    /**
     * Retrieve generated virtual try-on result.
     *
     * @param string $jobId
     * @return TryonResultInterface
     */
    public function getJobResult(string $jobId): TryonResultInterface;
}
