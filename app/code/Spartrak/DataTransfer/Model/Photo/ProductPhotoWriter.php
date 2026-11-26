<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\DataTransfer\Model\Product\GalleryLinks;
use Spartrak\DataTransfer\Model\Product\Importer;

/**
 * Gives products their photos in bulk: gallery entries, the four image roles
 * and the alt text — the same rows Magento's import or a product save
 * writes, written for thousands of products in a few batched transactions.
 *
 * WHY NOT MAGENTO'S IMPORT. Assigning photos needs none of what a product
 * import does for every row — validating every attribute, rebuilding URL
 * rewrites, reindexing price and search. Run through it, 8 908 image-only
 * rows took many minutes (and Check ran the validation a second time). Here
 * the same job is a handful of queries per 500 products. Photos are not in
 * any index (the storefront reads them straight from these tables), so the
 * caller only has to clear those products' page cache.
 *
 * Each product gets its own gallery row even when the FILE is shared
 * (PhotoStore): removing a photo from one product in the admin deletes that
 * gallery row, and must never take it off the 600 others.
 */
class ProductPhotoWriter
{
    private const BATCH = 500;

    /** Sheet column => the product attribute holding that image role. */
    public const ROLE_ATTRIBUTES = [
        PhotoRows::MAIN => 'image',
        PhotoRows::SMALL => 'small_image',
        PhotoRows::THUMBNAIL => 'thumbnail',
        PhotoRows::SWATCH => 'swatch_image',
    ];

    /** The alt text of every role the storefront shows (Helper\Image::getLabel() reads "<role>_label"). */
    private const LABEL_ATTRIBUTES = ['image_label', 'small_image_label', 'thumbnail_label'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool,
        private readonly EavConfig $eavConfig,
        private readonly GalleryLinks $galleryLinks,
        private readonly PhotoStore $photoStore
    ) {
    }

    /**
     * @param array<int, array<string, string>> $cellsByProduct product id => the row's image cells
     *        (PhotoRows codes; a role cell is a stored path or an uploaded photo name, empty = keep;
     *        More images is a comma list; alt text empty = keep, the clear marker = remove)
     * @param array<string, string> $uploaded lower-cased photo name => its absolute path in the upload batch
     * @return int[] the products that changed
     */
    public function write(array $cellsByProduct, array $uploaded): array
    {
        $cellsByProduct = array_filter($cellsByProduct, fn (array $cells): bool => $this->touches($cells));

        if ($cellsByProduct === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $links = $this->linkIds(array_keys($cellsByProduct), $linkField);
        // A product deleted since the preview: nothing to give photos to.
        $cellsByProduct = array_intersect_key($cellsByProduct, $links);

        if ($cellsByProduct === []) {
            return [];
        }

        $connection->beginTransaction();

        try {
            foreach (array_chunk($cellsByProduct, self::BATCH, true) as $chunk) {
                $gallery = $this->galleryLinks->forProducts(array_keys($chunk));
                $positions = $this->lastPositions(array_map(static fn (int $id): int => $links[$id], array_keys($chunk)), $linkField);
                $varchar = [];
                $values = [];
                $toEntity = [];

                foreach ($chunk as $productId => $cells) {
                    $linkId = $links[$productId];
                    $have = array_flip($gallery[$productId] ?? []);
                    $position = $positions[$linkId] ?? 0;

                    foreach (self::ROLE_ATTRIBUTES as $code => $attribute) {
                        if (($cells[$code] ?? '') !== '') {
                            $varchar[] = $this->varcharRow($attribute, $linkId, $this->path($cells[$code], $uploaded), $linkField);
                        }
                    }

                    $alt = $cells[PhotoRows::ALT] ?? '';

                    if ($alt !== '') {
                        foreach (self::LABEL_ATTRIBUTES as $attribute) {
                            $varchar[] = $this->varcharRow($attribute, $linkId, $alt === Importer::EMPTY_VALUE ? null : $alt, $linkField);
                        }
                    }

                    foreach ($this->galleryPaths($cells, $uploaded) as $path) {
                        if (isset($have[$path])) {
                            continue;
                        }

                        $valueId = $this->insertGalleryValue($path);
                        $values[] = ['value_id' => $valueId, 'store_id' => 0, $linkField => $linkId,
                            'label' => null, 'position' => ++$position, 'disabled' => 0];
                        $toEntity[] = ['value_id' => $valueId, $linkField => $linkId];
                        $have[$path] = true;
                    }
                }

                if ($toEntity !== []) {
                    $connection->insertMultiple($this->resource->getTableName(Gallery::GALLERY_VALUE_TO_ENTITY_TABLE), $toEntity);
                    $connection->insertMultiple($this->resource->getTableName(Gallery::GALLERY_VALUE_TABLE), $values);
                }

                foreach ($this->byTable($varchar) as $table => $rows) {
                    $connection->insertOnDuplicate($table, $rows, ['value']);
                }
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }

        return array_keys($cellsByProduct);
    }

    /**
     * @param array<string, string> $cells
     */
    private function touches(array $cells): bool
    {
        foreach ([...PhotoRows::ROLES, PhotoRows::MORE, PhotoRows::ALT] as $code) {
            if (($cells[$code] ?? '') !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Every image the product must have in its gallery: its role images and its extras.
     *
     * @param array<string, string> $cells
     * @param array<string, string> $uploaded
     * @return string[] stored paths
     */
    private function galleryPaths(array $cells, array $uploaded): array
    {
        $tokens = array_filter(array_map('trim', explode(',', $cells[PhotoRows::MORE] ?? '')), 'strlen');

        foreach (PhotoRows::ROLES as $code) {
            if (($cells[$code] ?? '') !== '') {
                $tokens[] = $cells[$code];
            }
        }

        return array_values(array_unique(array_map(fn (string $token): string => $this->path($token, $uploaded), $tokens)));
    }

    /**
     * A stored path stays as it is; an uploaded photo's name becomes the path
     * PhotoStore keeps it at.
     *
     * @param array<string, string> $uploaded
     * @throws LocalizedException for a name that is neither (PhotoRows rules this out first)
     */
    private function path(string $token, array $uploaded): string
    {
        if (str_starts_with($token, '/')) {
            return $token;
        }

        $source = $uploaded[mb_strtolower($token)] ?? null;

        if ($source === null) {
            throw new LocalizedException(__('The photo "%1" was not uploaded with the sheet.', $token));
        }

        return $this->photoStore->store($source, basename($source));
    }

    private function insertGalleryValue(string $path): int
    {
        $connection = $this->resource->getConnection();
        $connection->insert($this->resource->getTableName(Gallery::GALLERY_TABLE), [
            'attribute_id' => $this->attributeId('media_gallery'),
            'value' => $path,
            'media_type' => 'image',
            'disabled' => 0,
        ]);

        return (int) $connection->lastInsertId($this->resource->getTableName(Gallery::GALLERY_TABLE));
    }

    /**
     * @return array{table: string, row: array<string, int|string|null>}
     */
    private function varcharRow(string $attribute, int $linkId, ?string $value, string $linkField): array
    {
        return [
            'table' => $this->eavConfig->getAttribute(Product::ENTITY, $attribute)->getBackendTable(),
            'row' => ['attribute_id' => $this->attributeId($attribute), 'store_id' => 0, $linkField => $linkId, 'value' => $value],
        ];
    }

    /**
     * @param array<int, array{table: string, row: array<string, int|string|null>}> $rows
     * @return array<string, array<int, array<string, int|string|null>>>
     */
    private function byTable(array $rows): array
    {
        $tables = [];

        foreach ($rows as ['table' => $table, 'row' => $row]) {
            $tables[$table][] = $row;
        }

        return $tables;
    }

    private function attributeId(string $code): int
    {
        $id = (int) $this->eavConfig->getAttribute(Product::ENTITY, $code)->getId();

        if ($id === 0) {
            throw new LocalizedException(__('The product attribute "%1" does not exist.', $code));
        }

        return $id;
    }

    /**
     * @param int[] $productIds
     * @return array<int, int> product id => link id (the row id on Adobe Commerce, the entity id otherwise)
     */
    private function linkIds(array $productIds, string $linkField): array
    {
        $connection = $this->resource->getConnection();
        $links = [];

        foreach (array_chunk($productIds, self::BATCH) as $chunk) {
            $select = $connection->select()
                ->from($this->resource->getTableName('catalog_product_entity'), ['entity_id', $linkField])
                ->where('entity_id IN (?)', $chunk, \Zend_Db::INT_TYPE);

            foreach ($connection->fetchPairs($select) as $entityId => $linkId) {
                $links[(int) $entityId] = (int) $linkId;
            }
        }

        return $links;
    }

    /**
     * @param int[] $linkIds
     * @return array<int, int> link id => highest gallery position it has
     */
    private function lastPositions(array $linkIds, string $linkField): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(Gallery::GALLERY_VALUE_TABLE), [$linkField, 'MAX(position)'])
            ->where("$linkField IN (?)", $linkIds, \Zend_Db::INT_TYPE)
            ->group($linkField);

        return array_map('intval', $connection->fetchPairs($select));
    }
}
