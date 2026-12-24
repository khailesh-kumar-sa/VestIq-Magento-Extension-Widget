<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Test\Unit;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;
use VirtualTryOn\FashionAI\Api\Data\TryonJobInterface;
use VirtualTryOn\FashionAI\Api\Data\TryonJobInterfaceFactory;
use VirtualTryOn\FashionAI\Api\Data\TryonResultInterfaceFactory;
use VirtualTryOn\FashionAI\Api\EligibilityManagementInterface;
use VirtualTryOn\FashionAI\Model\AiClient;
use VirtualTryOn\FashionAI\Model\Config;
use VirtualTryOn\FashionAI\Model\Data\EligibilityResult;
use VirtualTryOn\FashionAI\Model\Data\TryonJob;
use VirtualTryOn\FashionAI\Model\ProductView\ImageValidator;
use VirtualTryOn\FashionAI\Model\TryonManagement;

class TryonManagementTest extends TestCase
{
    public function testStartTryonRejectsIneligibleProductServerSide(): void
    {
        $eligibilityResult = (new EligibilityResult())
            ->setEligible(false)
            ->setReasonCode('PRODUCT_VIEW_IMAGES_MISSING')
            ->setMessage('Missing views.');

        $eligibility = $this->createMock(EligibilityManagementInterface::class);
        $eligibility->method('getEligibility')->with(99)->willReturn($eligibilityResult);

        $jobFactory = $this->createMock(TryonJobInterfaceFactory::class);
        $jobFactory->method('create')->willReturn(new TryonJob());

        $service = new TryonManagement(
            $eligibility,
            $this->createMock(ProductRepositoryInterface::class),
            $this->createMock(ImageValidator::class),
            $jobFactory,
            $this->createMock(TryonResultInterfaceFactory::class),
            $this->createMock(ResourceConnection::class),
            $this->createMock(AiClient::class),
            $this->createMock(Config::class)
        );

        $job = $service->startTryon(99, 'tok', 'MALE', 'M');
        $this->assertFalse($job->getSuccess());
        $this->assertSame(TryonJobInterface::STATUS_FAILED, $job->getStatus());
        $this->assertSame('PRODUCT_VIEW_IMAGES_MISSING', $job->getErrorCode());
    }
}
