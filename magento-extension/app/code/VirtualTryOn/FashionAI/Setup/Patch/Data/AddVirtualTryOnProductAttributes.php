<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Frontend\Image as ImageFrontend;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use VirtualTryOn\FashionAI\Model\Attribute\Source\CompatibilityClassification;
use VirtualTryOn\FashionAI\Model\Attribute\Source\ProductCategoryType;

class AddVirtualTryOnProductAttributes implements DataPatchInterface
{
    private const ATTRIBUTE_GROUP = 'Virtual Try-On';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    public function apply(): self
    {
        $this->moduleDataSetup->getConnection()->startSetup();

        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $eavSetup->addAttribute(
            Product::ENTITY,
            'vto_tryon_required',
            [
                'type' => 'int',
                'label' => 'Enable Virtual Try-On for this product',
                'input' => 'boolean',
                'source' => \Magento\Eav\Model\Entity\Attribute\Source\Boolean::class,
                'default' => 0,
                'global' => ScopedAttributeInterface::SCOPE_STORE,
                'visible' => true,
                'required' => false,
                'user_defined' => true,
                'group' => self::ATTRIBUTE_GROUP,
                'sort_order' => 10,
                'used_in_product_listing' => true,
            ]
        );

        $eavSetup->addAttribute(
            Product::ENTITY,
            'vto_classification',
            [
                'type' => 'varchar',
                'label' => 'Virtual Try-On Compatibility Classification',
                'input' => 'select',
                'source' => CompatibilityClassification::class,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'visible' => true,
                'required' => false,
                'user_defined' => true,
                'group' => self::ATTRIBUTE_GROUP,
                'sort_order' => 20,
            ]
        );

        $eavSetup->addAttribute(
            Product::ENTITY,
            'vto_garment_category',
            [
                'type' => 'varchar',
                'label' => 'Virtual Try-On Garment / Accessory Category',
                'input' => 'select',
                'source' => ProductCategoryType::class,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'visible' => true,
                'required' => false,
                'user_defined' => true,
                'group' => self::ATTRIBUTE_GROUP,
                'sort_order' => 30,
            ]
        );

        $eavSetup->addAttribute(
            Product::ENTITY,
            'vto_size_chart',
            [
                'type' => 'text',
                'label' => 'Virtual Try-On Size Chart (JSON)',
                'input' => 'textarea',
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'visible' => true,
                'required' => false,
                'user_defined' => true,
                'group' => self::ATTRIBUTE_GROUP,
                'sort_order' => 40,
                'note' => 'Optional JSON mapping XS/S/M/L/XL/XXL/FREESIZE to chest_cm, waist_cm, height_cm, weight_kg ranges.',
            ]
        );

        $viewAttributes = [
            'vto_view_front' => ['label' => 'Virtual Try-On Product View: Front View (Required)', 'sort' => 50],
            'vto_view_back' => ['label' => 'Virtual Try-On Product View: Back View (Required)', 'sort' => 60],
            'vto_view_side1' => ['label' => 'Virtual Try-On Product View: Side View 1 (Required)', 'sort' => 70],
            'vto_view_side2' => ['label' => 'Virtual Try-On Product View: Side View 2 (Required)', 'sort' => 80],
            'vto_view_other' => ['label' => 'Virtual Try-On Product View: Other View (Optional Detail — Collar / Pallu)', 'sort' => 90],
        ];

        foreach ($viewAttributes as $code => $meta) {
            $eavSetup->addAttribute(
                Product::ENTITY,
                $code,
                [
                    'type' => 'varchar',
                    'label' => $meta['label'],
                    'input' => 'media_image',
                    'frontend' => ImageFrontend::class,
                    'global' => ScopedAttributeInterface::SCOPE_STORE,
                    'visible' => true,
                    'required' => false,
                    'user_defined' => true,
                    'group' => self::ATTRIBUTE_GROUP,
                    'sort_order' => $meta['sort'],
                    'used_in_product_listing' => false,
                ]
            );
        }

        $eavSetup->addAttribute(
            Product::ENTITY,
            'vto_other_highlight_note',
            [
                'type' => 'varchar',
                'label' => 'Virtual Try-On Highlighted Detail Note (Optional)',
                'input' => 'text',
                'global' => ScopedAttributeInterface::SCOPE_STORE,
                'visible' => true,
                'required' => false,
                'user_defined' => true,
                'group' => self::ATTRIBUTE_GROUP,
                'sort_order' => 95,
                'note' => 'Optional detail to highlight (e.g. "Mandarin Collar", "Zari Saree Pallu").',
            ]
        );

        $this->moduleDataSetup->getConnection()->endSetup();
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
