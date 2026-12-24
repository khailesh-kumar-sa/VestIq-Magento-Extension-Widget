<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model\ProductView;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use VirtualTryOn\FashionAI\Model\AiClient;
use VirtualTryOn\FashionAI\Model\Config;

class ImageValidator
{
    public const VIEW_ATTRIBUTES = [
        'FRONT' => 'vto_view_front',
        'BACK' => 'vto_view_back',
        'SIDE_1' => 'vto_view_side1',
        'SIDE_2' => 'vto_view_side2',
    ];

    public const OPTIONAL_VIEW_ATTRIBUTES = [
        'OTHER' => 'vto_view_other',
    ];

    public const STATUS_VALID = 'VALID';
    public const STATUS_INVALID = 'INVALID';
    public const STATUS_PENDING = 'PENDING';

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly Filesystem $filesystem,
        private readonly Config $config,
        private readonly AiClient $aiClient
    ) {
    }

    /**
     * Sync and validate the four product-view images for a Magento product.
     *
     * @param ProductInterface $product
     * @return array{valid: bool, missing: string[], invalid: array<string, string>}
     */
    public function validateAndSyncProductViews(ProductInterface $product): array
    {
        $productId = (int)$product->getId();
        $sku = (string)$product->getSku();
        $mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $maxBytes = $this->config->getMaxImageSizeMb() * 1024 * 1024;
        $allowedFormats = $this->config->getAllowedFormats();

        $missing = [];
        $invalid = [];
        $viewsPayload = [];

        foreach (self::VIEW_ATTRIBUTES as $viewType => $attrCode) {
            $relPath = (string)$product->getData($attrCode);
            if ($relPath === '' || $relPath === 'no_selection') {
                $missing[] = $viewType;
                $this->upsertViewRecord($productId, $sku, $viewType, '', self::STATUS_INVALID, 'PRODUCT_VIEW_IMAGES_MISSING');
                continue;
            }

            $catalogMediaPath = 'catalog/product/' . ltrim($relPath, '/');
            if (!$mediaDir->isExist($catalogMediaPath)) {
                $missing[] = $viewType;
                $this->upsertViewRecord($productId, $sku, $viewType, $catalogMediaPath, self::STATUS_INVALID, 'PRODUCT_VIEW_IMAGES_MISSING');
                continue;
            }

            $absPath = $mediaDir->getAbsolutePath($catalogMediaPath);
            $ext = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedFormats, true)) {
                $invalid[$viewType] = 'INVALID_IMAGE';
                $this->upsertViewRecord($productId, $sku, $viewType, $catalogMediaPath, self::STATUS_INVALID, 'INVALID_IMAGE');
                continue;
            }

            $size = @filesize($absPath);
            if ($size === false || $size <= 0 || $size > $maxBytes) {
                $invalid[$viewType] = 'INVALID_IMAGE';
                $this->upsertViewRecord($productId, $sku, $viewType, $catalogMediaPath, self::STATUS_INVALID, 'INVALID_IMAGE');
                continue;
            }

            $raw = @file_get_contents($absPath);
            if ($raw === false) {
                $invalid[$viewType] = 'INVALID_IMAGE';
                $this->upsertViewRecord($productId, $sku, $viewType, $catalogMediaPath, self::STATUS_INVALID, 'INVALID_IMAGE');
                continue;
            }

            $viewsPayload[$viewType] = [
                'path' => $catalogMediaPath,
                'image_base64' => base64_encode($raw),
            ];
        }

        // Validate optional OTHER detail view (e.g., shirt collar / saree pallu) if uploaded
        foreach (self::OPTIONAL_VIEW_ATTRIBUTES as $viewType => $attrCode) {
            $relPath = (string)$product->getData($attrCode);
            if ($relPath === '' || $relPath === 'no_selection') {
                continue;
            }
            $catalogMediaPath = 'catalog/product/' . ltrim($relPath, '/');
            if (!$mediaDir->isExist($catalogMediaPath)) {
                continue;
            }
            $absPath = $mediaDir->getAbsolutePath($catalogMediaPath);
            $ext = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
            $size = @filesize($absPath);
            if (!in_array($ext, $allowedFormats, true) || $size === false || $size <= 0 || $size > $maxBytes) {
                $invalid[$viewType] = 'INVALID_IMAGE';
                $this->upsertViewRecord($productId, $sku, $viewType, $catalogMediaPath, self::STATUS_INVALID, 'INVALID_IMAGE');
                continue;
            }
            $raw = @file_get_contents($absPath);
            if ($raw !== false) {
                $viewsPayload[$viewType] = [
                    'path' => $catalogMediaPath,
                    'image_base64' => base64_encode($raw),
                ];
            }
        }

        if (count($viewsPayload) > 0) {
            $aiResponse = $this->aiClient->post('/internal/validate-product-views', [
                'product_id' => $productId,
                'sku' => $sku,
                'garment_category' => (string)$product->getData('vto_garment_category'),
                'enable_folded_detection' => $this->config->isFoldedDetectionEnabled(),
                'views' => array_map(
                    fn(string $viewType, array $item) => [
                        'view_type' => $viewType,
                        'image_base64' => $item['image_base64'],
                    ],
                    array_keys($viewsPayload),
                    array_values($viewsPayload)
                ),
            ]);

            $results = $aiResponse['results'] ?? [];
            foreach ($viewsPayload as $viewType => $item) {
                $viewRes = $results[$viewType] ?? null;
                if (is_array($viewRes) && ($viewRes['valid'] ?? false) === true) {
                    $this->upsertViewRecord($productId, $sku, $viewType, $item['path'], self::STATUS_VALID, null);
                } elseif (is_array($viewRes)) {
                    $errCode = (string)($viewRes['error_code'] ?? 'PRODUCT_VIEW_IMAGE_INVALID');
                    $invalid[$viewType] = $errCode;
                    $this->upsertViewRecord($productId, $sku, $viewType, $item['path'], self::STATUS_INVALID, $errCode);
                } else {
                    // AI service unreachable during save: mark PENDING so product is not falsely eligible
                    $invalid[$viewType] = 'AI_SERVICE_UNAVAILABLE';
                    $this->upsertViewRecord($productId, $sku, $viewType, $item['path'], self::STATUS_PENDING, 'AI_SERVICE_UNAVAILABLE');
                }
            }
        }

        return [
            'valid' => empty($missing) && empty($invalid),
            'missing' => $missing,
            'invalid' => $invalid,
        ];
    }

    /**
     * Load persisted view records for a product.
     *
     * @param int $productId
     * @return array<string, array<string, mixed>>
     */
    public function getProductViews(int $productId): array
    {
        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('VTO_PRODUCT_VIEWS');
        $select = $conn->select()->from($table)->where('product_id = ?', $productId);
        $rows = $conn->fetchAll($select);

        $mapped = [];
        foreach ($rows as $row) {
            $mapped[(string)$row['view_type']] = $row;
        }
        return $mapped;
    }

    /**
     * Read base64-encoded product views from Magento media storage.
     *
     * @param int $productId
     * @return array<string, string>
     */
    public function getEncodedProductViews(int $productId): array
    {
        $mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $records = $this->getProductViews($productId);
        $encoded = [];

        foreach (array_merge(array_keys(self::VIEW_ATTRIBUTES), array_keys(self::OPTIONAL_VIEW_ATTRIBUTES)) as $viewType) {
            $path = (string)($records[$viewType]['image_path'] ?? '');
            if ($path !== '' && $mediaDir->isExist($path)) {
                $raw = @file_get_contents($mediaDir->getAbsolutePath($path));
                if ($raw !== false) {
                    $encoded[$viewType] = base64_encode($raw);
                }
            }
        }

        return $encoded;
    }

    private function upsertViewRecord(
        int $productId,
        string $sku,
        string $viewType,
        string $imagePath,
        string $status,
        ?string $error
    ): void {
        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('VTO_PRODUCT_VIEWS');

        $conn->insertOnDuplicate(
            $table,
            [
                'product_id' => $productId,
                'sku' => $sku,
                'view_type' => $viewType,
                'image_path' => $imagePath,
                'validation_status' => $status,
                'validation_error' => $error,
            ],
            ['sku', 'image_path', 'validation_status', 'validation_error']
        );
    }
}
