<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;

class CompatibilityClassification extends AbstractSource
{
    public const MALE_EXCLUSIVE = 'MALE_EXCLUSIVE';
    public const FEMALE_EXCLUSIVE = 'FEMALE_EXCLUSIVE';
    public const UNISEX = 'UNISEX';
    public const KIDS_EXCLUSIVE = 'KIDS_EXCLUSIVE';

    public function getAllOptions(): array
    {
        if ($this->_options === null) {
            $this->_options = [
                ['label' => __('-- Please Select --'), 'value' => ''],
                ['label' => __('Male Exclusive'), 'value' => self::MALE_EXCLUSIVE],
                ['label' => __('Female Exclusive'), 'value' => self::FEMALE_EXCLUSIVE],
                ['label' => __('Unisex (Adult)'), 'value' => self::UNISEX],
                ['label' => __('Kids Exclusive'), 'value' => self::KIDS_EXCLUSIVE],
            ];
        }
        return $this->_options;
    }
}
