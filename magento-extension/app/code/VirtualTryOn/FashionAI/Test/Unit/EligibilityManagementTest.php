<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Test\Unit;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use PHPUnit\Framework\TestCase;
use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterface;
use VirtualTryOn\FashionAI\Api\Data\EligibilityResultInterfaceFactory;
use VirtualTryOn\FashionAI\Model\Config;
use VirtualTryOn\FashionAI\Model\Data\EligibilityResult;
use VirtualTryOn\FashionAI\Model\EligibilityManagement;
use VirtualTryOn\FashionAI\Model\ProductView\ImageValidator;

class EligibilityManagementTest extends TestCase
{
    public function testIneligibleWhenTryonDisabled(): void
    {
        $product = $this->createMock(ProductInterface::class);
        $product->method('getSku')->willReturn('SKU-1');
        $product->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $product->method('getData')->willReturnMap([
            ['vto_tryon_required', null, 0],
        ]);

        $repo = $this->createMock(ProductRepositoryInterface::class);
        $repo->method('getById')->with(1)->willReturn($product);

        $factory = $this->createMock(EligibilityResultInterfaceFactory::class);
        $factory->method('create')->willReturn(new EligibilityResult());

        $validator = $this->createMock(ImageValidator::class);
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);

        $service = new EligibilityManagement($repo, $factory, $validator, $config);
        $res = $service->getEligibility(1);

        $this->assertFalse($res->getEligible());
        $this->assertSame(EligibilityResultInterface::REASON_TRYON_NOT_ENABLED, $res->getReasonCode());
    }

    public function testIneligibleWhenViewsMissing(): void
    {
        $product = $this->createMock(ProductInterface::class);
        $product->method('getSku')->willReturn('SKU-2');
        $product->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getData')->willReturnMap([
            ['vto_tryon_required', null, 1],
            ['vto_classification', null, 'MALE_EXCLUSIVE'],
            ['vto_garment_category', null, 'shirt'],
        ]);

        $repo = $this->createMock(ProductRepositoryInterface::class);
        $repo->method('getById')->with(2)->willReturn($product);

        $factory = $this->createMock(EligibilityResultInterfaceFactory::class);
        $factory->method('create')->willReturn(new EligibilityResult());

        $validator = $this->createMock(ImageValidator::class);
        $validator->method('getProductViews')->with(2)->willReturn([
            'FRONT' => ['image_path' => 'a.jpg', 'validation_status' => 'VALID'],
        ]);

        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getKidsCategoryIds')->willReturn([]);

        $service = new EligibilityManagement($repo, $factory, $validator, $config);
        $res = $service->getEligibility(2);

        $this->assertFalse($res->getEligible());
        $this->assertSame(EligibilityResultInterface::REASON_IMAGES_MISSING, $res->getReasonCode());
        $this->assertSame(['BACK', 'SIDE_1', 'SIDE_2'], $res->getMissingViews());
    }

    public function testEligibleWhenAllFourViewsValid(): void
    {
        $product = $this->createMock(ProductInterface::class);
        $product->method('getSku')->willReturn('SKU-3');
        $product->method('getStatus')->willReturn(Status::STATUS_ENABLED);
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getData')->willReturnMap([
            ['vto_tryon_required', null, 1],
            ['vto_classification', null, 'FEMALE_EXCLUSIVE'],
            ['vto_garment_category', null, 'kurti'],
            ['vto_size_chart', null, ''],
        ]);

        $repo = $this->createMock(ProductRepositoryInterface::class);
        $repo->method('getById')->with(3)->willReturn($product);

        $factory = $this->createMock(EligibilityResultInterfaceFactory::class);
        $factory->method('create')->willReturn(new EligibilityResult());

        $validator = $this->createMock(ImageValidator::class);
        $validator->method('getProductViews')->with(3)->willReturn([
            'FRONT' => ['image_path' => 'f.jpg', 'validation_status' => 'VALID'],
            'BACK' => ['image_path' => 'b.jpg', 'validation_status' => 'VALID'],
            'SIDE_1' => ['image_path' => 's1.jpg', 'validation_status' => 'VALID'],
            'SIDE_2' => ['image_path' => 's2.jpg', 'validation_status' => 'VALID'],
        ]);

        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getKidsCategoryIds')->willReturn([]);

        $service = new EligibilityManagement($repo, $factory, $validator, $config);
        $res = $service->getEligibility(3);

        $this->assertTrue($res->getEligible());
        $this->assertNull($res->getReasonCode());
    }
}
