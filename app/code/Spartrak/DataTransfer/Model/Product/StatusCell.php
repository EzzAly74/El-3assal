<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Phrase;
use Magento\Store\Model\Store;

/**
 * The sheet's status cell, turned into what Magento's import needs.
 *
 * Magento's product import reads `product_online` strictly: 1 is enabled, and
 * ANY other non-empty value — "Enabled" included — is saved as disabled. Worse,
 * on a default-scope row an EMPTY cell is saved as disabled too
 * (Import\Product::_customFieldsMapping()). So:
 *   - a cell is accepted as 1 / 2, yes / no, or the status labels in English
 *     or the admin's language (sheets exported before status travelled as a
 *     number carry "Enabled"), and anything else is a row error, never a
 *     silent disable;
 *   - an empty cell keeps the product's current status, which is what "empty
 *     means leave it" promises everywhere else on the sheet; a NEW product
 *     with no status is created enabled, as the admin product form does.
 */
class StatusCell
{
    /** @var array<string, int>|null normalised label => status */
    private ?array $labels = null;

    /** @var array<string, int>|null lower-cased SKU => stored default-scope status */
    private ?array $current = null;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * @return int|null Status::STATUS_ENABLED / STATUS_DISABLED, or null when the value is not a status
     */
    public function parse(string $value): ?int
    {
        if ($this->labels === null) {
            $this->labels = [
                '1' => Status::STATUS_ENABLED,
                '2' => Status::STATUS_DISABLED,
                'yes' => Status::STATUS_ENABLED,
                'no' => Status::STATUS_DISABLED,
            ];

            foreach (Status::getOptionArray() as $status => $label) {
                $this->labels[ColumnSet::normaliseLabel((string) $label)] = (int) $status;
                // The untranslated label too, whatever the admin's language.
                if ($label instanceof Phrase) {
                    $this->labels[ColumnSet::normaliseLabel($label->getText())] = (int) $status;
                }
            }
        }

        $key = ColumnSet::normaliseLabel($value);

        // A number cell can come back from Excel as "1.0".
        if (is_numeric($key) && (float) $key === (float) (int) $key) {
            $key = (string) (int) $key;
        }

        return $this->labels[$key] ?? null;
    }

    /**
     * The status an empty cell resolves to: the stored one, or enabled for a new SKU.
     */
    public function forEmptyCell(string $sku): int
    {
        if ($this->current === null) {
            $this->current = $this->loadCurrent();
        }

        return $this->current[mb_strtolower($sku)] ?? Status::STATUS_ENABLED;
    }

    /**
     * Every product's default-scope status in one query — loaded only when a
     * sheet actually has an empty status cell.
     *
     * @return array<string, int>
     */
    private function loadCurrent(): array
    {
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $attributeId = (int) $this->eavConfig->getAttribute(Product::ENTITY, 'status')->getId();
        $connection = $this->resource->getConnection();

        $select = $connection->select()
            ->from(['e' => $this->resource->getTableName('catalog_product_entity')], ['sku'])
            ->joinInner(
                ['s' => $this->resource->getTableName('catalog_product_entity_int')],
                implode(' AND ', [
                    "s.$linkField = e.$linkField",
                    $connection->quoteInto('s.attribute_id = ?', $attributeId),
                    $connection->quoteInto('s.store_id = ?', Store::DEFAULT_STORE_ID),
                ]),
                ['value']
            );

        $current = [];

        foreach ($connection->fetchPairs($select) as $sku => $status) {
            $current[mb_strtolower((string) $sku)] = (int) $status;
        }

        return $current;
    }
}
