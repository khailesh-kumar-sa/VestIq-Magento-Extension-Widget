<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Api\SearchCriteriaBuilder;
use VirtualTryOn\FashionAI\Model\Attribute\Source\CompatibilityClassification;

/**
 * Dynamically infers product attributes, classifications, colours, sizes, and categories
 * directly from the existing Magento master storefront catalogue with zero hardcoded products.
 */
class CatalogueInference
{
    /** @var array<int, string> */
    private array $categoryNameCache = [];

    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly Config $config
    ) {
    }

    /**
     * Infer compatibility classification from explicit attribute, Kids category IDs,
     * or existing Magento category names / product name / description.
     */
    public function inferClassification(ProductInterface $product): string
    {
        $explicit = trim((string)$product->getData('vto_classification'));
        if ($explicit !== '') {
            return $explicit;
        }

        $productCatIds = array_map('intval', (array)$product->getCategoryIds());
        $kidsCategoryIds = $this->config->getKidsCategoryIds();
        if (!empty(array_intersect($kidsCategoryIds, $productCatIds))) {
            return CompatibilityClassification::KIDS_EXCLUSIVE;
        }

        $text = strtolower($this->collectProductContextText($product, $productCatIds));

        if (preg_match('/\b(kids|kid|children|child|boys|boy|girls|girl|toddler|junior|infant)\b/', $text)) {
            return CompatibilityClassification::KIDS_EXCLUSIVE;
        }
        if (preg_match('/\b(women|woman|female|ladies|lady|saree|sari|chudidhar|churidar|kurti|handbag|blouse|lehenga)\b/', $text)) {
            return CompatibilityClassification::FEMALE_EXCLUSIVE;
        }
        if (preg_match('/\b(men|man|male|gents|gentleman|dhoti|veshti|sherwani|kurta\s*pajama)\b/', $text)) {
            return CompatibilityClassification::MALE_EXCLUSIVE;
        }

        return CompatibilityClassification::UNISEX;
    }

    /**
     * Infer garment or accessory category from explicit attribute or existing Magento metadata.
     */
    public function inferGarmentCategory(ProductInterface $product): string
    {
        $explicit = trim((string)$product->getData('vto_garment_category'));
        if ($explicit !== '') {
            return strtolower($explicit);
        }

        $productCatIds = array_map('intval', (array)$product->getCategoryIds());
        $text = strtolower($this->collectProductContextText($product, $productCatIds));

        $keywordMap = [
            'sunglasses' => ['sunglass', 'shades'],
            'spectacles' => ['spectacle', 'eyeglass', 'reading glass', 'optical frame'],
            'handbag' => ['handbag', 'tote bag', 'shoulder bag', 'clutch', 'purse'],
            'belt' => ['belt', 'waistband'],
            'cap' => ['baseball cap', 'snapback', 'cap'],
            'hat' => ['fedora', 'sun hat', 'beanie', 'hat'],
            'saree' => ['saree', 'sari'],
            'chudidhar' => ['chudidhar', 'churidar', 'salwar'],
            'kurti' => ['kurti', 'kurta'],
            'sherwani' => ['sherwani'],
            'dhoti' => ['dhoti', 'veshti', 'mundu'],
            'dress' => ['dress', 'gown', 'frock'],
            'jeans' => ['jeans', 'denim'],
            'trousers' => ['trouser', 'pant', 'chino', 'slack'],
            'tshirt' => ['t-shirt', 'tshirt', 'tee', 'polo'],
            'shirt' => ['shirt', 'blouse', 'top'],
            'traditional' => ['traditional', 'ethnic', 'festive'],
        ];

        foreach ($keywordMap as $category => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($text, $kw)) {
                    return $category;
                }
            }
        }

        return 'shirt';
    }

    /**
     * Extract actual colours available for a product (simple or configurable variants).
     *
     * @return string[]
     */
    public function extractProductColors(ProductInterface $product): array
    {
        $colors = [];
        $colorText = $this->readAttributeLabel($product, 'color');
        if ($colorText !== '') {
            $colors[] = $colorText;
        }

        if ($product->getTypeId() === Configurable::TYPE_CODE) {
            $typeInstance = $product->getTypeInstance();
            if (method_exists($typeInstance, 'getUsedProducts')) {
                foreach ($typeInstance->getUsedProducts($product) as $child) {
                    $c = $this->readAttributeLabel($child, 'color');
                    if ($c !== '' && !in_array($c, $colors, true)) {
                        $colors[] = $c;
                    }
                }
            }
        }

        return $colors;
    }

    /**
     * Extract actual sizes available for a product from size chart, size attribute, or configurable children.
     *
     * @return string[]
     */
    public function extractProductSizes(ProductInterface $product): array
    {
        $chartJson = (string)$product->getData('vto_size_chart');
        if ($chartJson !== '') {
            $decoded = json_decode($chartJson, true);
            if (is_array($decoded) && !empty($decoded)) {
                return array_values(array_map('strval', array_keys($decoded)));
            }
        }

        $sizes = [];
        $sizeText = $this->readAttributeLabel($product, 'size');
        if ($sizeText !== '') {
            $sizes[] = $sizeText;
        }

        if ($product->getTypeId() === Configurable::TYPE_CODE) {
            $typeInstance = $product->getTypeInstance();
            if (method_exists($typeInstance, 'getUsedProducts')) {
                foreach ($typeInstance->getUsedProducts($product) as $child) {
                    $s = $this->readAttributeLabel($child, 'size');
                    if ($s !== '' && !in_array($s, $sizes, true)) {
                        $sizes[] = $s;
                    }
                }
            }
        }

        return !empty($sizes) ? $sizes : ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
    }

    /**
     * Retrieve dynamic filter options (colours, sizes, categories) directly from active Magento catalogue.
     *
     * @return array{colors: string[], sizes: string[], categories: string[]}
     */
    public function getDynamicCatalogueFilters(): array
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('status', Status::STATUS_ENABLED)
            ->setPageSize(200)
            ->create();

        $products = $this->productRepository->getList($searchCriteria)->getItems();
        $colors = [];
        $sizes = [];
        $categories = [];

        foreach ($products as $product) {
            foreach ($this->extractProductColors($product) as $c) {
                $colors[$c] = true;
            }
            foreach ($this->extractProductSizes($product) as $s) {
                $sizes[$s] = true;
            }
            $cat = $this->inferGarmentCategory($product);
            if ($cat !== '') {
                $categories[$cat] = true;
            }
        }

        $colorList = array_keys($colors);
        $categoryList = array_keys($categories);
        sort($colorList);
        sort($categoryList);

        return [
            'colors' => $colorList,
            'sizes' => array_keys($sizes),
            'categories' => $categoryList,
        ];
    }

    /**
     * @param int[] $categoryIds
     */
    private function collectProductContextText(ProductInterface $product, array $categoryIds): string
    {
        $parts = [
            (string)$product->getName(),
            strip_tags((string)$product->getData('description')),
            strip_tags((string)$product->getData('short_description')),
        ];

        foreach ($categoryIds as $catId) {
            $parts[] = $this->getCategoryName($catId);
        }

        return implode(' ', $parts);
    }

    private function getCategoryName(int $categoryId): string
    {
        if (isset($this->categoryNameCache[$categoryId])) {
            return $this->categoryNameCache[$categoryId];
        }
        try {
            $cat = $this->categoryRepository->get($categoryId);
            $name = (string)$cat->getName();
        } catch (\Throwable) {
            $name = '';
        }
        $this->categoryNameCache[$categoryId] = $name;
        return $name;
    }

    private function readAttributeLabel(ProductInterface $product, string $attributeCode): string
    {
        if (method_exists($product, 'getAttributeText')) {
            $text = $product->getAttributeText($attributeCode);
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }
        $val = $product->getData($attributeCode);
        return is_string($val) ? trim($val) : '';
    }
}
