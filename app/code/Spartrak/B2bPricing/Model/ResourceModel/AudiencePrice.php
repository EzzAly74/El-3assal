<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\ResourceModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * Reads one audience price attribute (b2b_company_price /
 * b2b_distributor_price) for a batch of products, in ONE query.
 *
 * WHY THIS EXISTS
 * ===============
 * A product collection selects only the attributes it was told to. The
 * catalogue listing selects every `used_in_product_listing` attribute and the
 * cart and wish list select their catalog_attributes.xml groups, which carry
 * both audience prices — but a custom collection (a home-page rail, a related
 * products block) chooses its own short list, and a product loaded without
 * its audience price was priced from the list price instead: a 10% tier on
 * 500 gave 450 where the distributor price of 350 should have given 315.
 *
 * Model\Price\Projector calls this for the products that arrived without the
 * attribute, so every surface prices by the same rule no matter who built the
 * collection. For a retail shopper it is never called.
 *
 * Store-scoped EAV semantics: the store's own value when it has a row, else
 * the default (store 0). The attributes are website-scoped, which Magento
 * stores as one row per store view of the website.
 */
class AudiencePrice
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly EavConfig $eavConfig,
        private readonly MetadataPool $metadataPool
    ) {
    }

    /**
     * @param int[] $productIds
     * @return array<int, float|null> product id => value; every id asked for is present
     */
    public function forProducts(string $attributeCode, array $productIds, int $storeId): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));

        if ($productIds === []) {
            return [];
        }

        $values = array_fill_keys($productIds, null);
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $attributeCode);
        $attributeId = (int) $attribute->getId();

        if ($attributeId <= 0) {
            return $values;
        }

        $connection = $this->resourceConnection->getConnection();
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $valueTable = $attribute->getBackendTable();

        $select = $connection->select()
            ->from(['e' => $this->resourceConnection->getTableName('catalog_product_entity')], ['entity_id'])
            ->joinLeft(
                ['d' => $valueTable],
                sprintf('d.%1$s = e.%1$s AND d.store_id = 0 AND d.attribute_id = %2$d', $linkField, $attributeId),
                []
            )
            ->where('e.entity_id IN (?)', $productIds, \Zend_Db::INT_TYPE);

        if ($storeId > 0) {
            $select->joinLeft(
                ['s' => $valueTable],
                sprintf(
                    's.%1$s = e.%1$s AND s.store_id = %2$d AND s.attribute_id = %3$d',
                    $linkField,
                    $storeId,
                    $attributeId
                ),
                ['value' => $connection->getCheckSql('s.value_id IS NULL', 'd.value', 's.value')]
            );
        } else {
            $select->columns(['value' => 'd.value']);
        }

        foreach ($connection->fetchPairs($select) as $productId => $value) {
            $values[(int) $productId] = $value === null ? null : (float) $value;
        }

        return $values;
    }
}
