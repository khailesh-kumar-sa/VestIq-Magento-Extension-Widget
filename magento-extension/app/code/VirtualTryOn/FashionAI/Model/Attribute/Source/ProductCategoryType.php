<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;

class ProductCategoryType extends AbstractSource
{
    public function getAllOptions(): array
    {
        if ($this->_options === null) {
            $this->_options = [
                ['label' => __('-- Please Select --'), 'value' => ''],
                ['label' => __('Shirt'), 'value' => 'shirt'],
                ['label' => __('T-Shirt'), 'value' => 'tshirt'],
                ['label' => __('Pants / Trousers'), 'value' => 'trousers'],
                ['label' => __('Jeans'), 'value' => 'jeans'],
                ['label' => __('Dhoti / Veshti'), 'value' => 'dhoti'],
                ['label' => __('Sherwani'), 'value' => 'sherwani'],
                ['label' => __('Saree'), 'value' => 'saree'],
                ['label' => __('Chudidhar'), 'value' => 'chudidhar'],
                ['label' => __('Kurti'), 'value' => 'kurti'],
                ['label' => __('Dress (Western / Modern)'), 'value' => 'dress'],
                ['label' => __('Traditional / Ethnic Wear'), 'value' => 'traditional'],
                ['label' => __('Sunglasses'), 'value' => 'sunglasses'],
                ['label' => __('Spectacles'), 'value' => 'spectacles'],
                ['label' => __('Cap'), 'value' => 'cap'],
                ['label' => __('Hat'), 'value' => 'hat'],
                ['label' => __('Handbag'), 'value' => 'handbag'],
                ['label' => __('Belt'), 'value' => 'belt'],
            ];
        }
        return $this->_options;
    }
}
