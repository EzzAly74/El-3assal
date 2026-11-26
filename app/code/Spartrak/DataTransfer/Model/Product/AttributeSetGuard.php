<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;

/**
 * Refuses a sheet cell that Magento's import would silently throw away.
 *
 * ===========================================================================
 * THE TRAP
 * ===========================================================================
 * CatalogImportExport writes only the attributes of the row's ATTRIBUTE SET
 * (AbstractType::prepareAttributesWithDefaultValueForSave()). A column for an
 * attribute outside the set is dropped without an error, so the admin is told
 * the import succeeded and nothing was saved. That is exactly how a whole
 * Manufacturer column vanished on 2026-11-24.
 *
 * So every CHANGED cell of an attribute column is checked against the row's
 * set — the sheet's attribute_set_code when it names one, the product's stored
 * set otherwise — and a cell that would be dropped is a row error naming the
 * attribute and the set. Unchanged cells are not checked: they cannot lose
 * anything.
 *
 * Cost: two indexed queries per import (the products' sets, and set
 * membership for the attributes involved), only when something changed.
 */
class AttributeSetGuard implements RowValidatorInterface
{
    /** Column kinds that are EAV attribute values Magento's import writes. */
    private const CHECKED_KINDS = ['text', 'number', 'date', 'select', 'multiselect', 'status'];

    public function __construct(
        private readonly ColumnSet $columnSet,
        private readonly ResourceConnection $resource,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function validate(array $rows, array $changes, array $productIds): array
    {
        $columns = $this->columnSet->forImport();
        /** @var array<int, array{0: int, 1: string, 2: string[]}> $checks [row number, sku, attribute codes] per row */
        $checks = [];
        $attributeCodes = [];

        foreach ($rows as $index => [$rowNumber, $values]) {
            $codes = [];

            foreach (array_keys($changes[$index] ?? []) as $importCode) {
                $column = $columns[$importCode] ?? null;

                if ($column === null || $column['attribute'] === null
                    || !in_array($column['kind'], self::CHECKED_KINDS, true)
                    || trim((string) ($values[$importCode] ?? '')) === ''
                ) {
                    continue;
                }

                $codes[] = $column['attribute'];
                $attributeCodes[$column['attribute']] = true;
            }

            if ($codes !== []) {
                $checks[$index] = [(int) $rowNumber, (string) ($values['sku'] ?? ''), $codes];
            }
        }

        if ($checks === []) {
            return [];
        }

        $attributeIds = $this->attributeIds(array_keys($attributeCodes));
        $setNames = $this->setNames();
        $setIdsByName = array_change_key_case(array_flip($setNames), CASE_LOWER);
        $storedSets = $this->storedSets(array_values($productIds));
        $setIds = [];

        foreach ($checks as $index => [, $sku]) {
            $named = mb_strtolower(trim((string) ($rows[$index][1]['attribute_set_code'] ?? '')));
            $id = $productIds[mb_strtolower($sku)] ?? null;
            $setIds[$index] = $named !== '' ? ($setIdsByName[$named] ?? 0) : ($id !== null ? ($storedSets[$id] ?? 0) : 0);
        }

        $membership = $this->membership(array_values(array_unique(array_filter($setIds))), array_values($attributeIds));
        $errors = [];

        foreach ($checks as $index => [$rowNumber, , $codes]) {
            $setId = $setIds[$index];

            // An unknown set is reported by Magento's own import already.
            if ($setId <= 0) {
                continue;
            }

            foreach ($codes as $code) {
                $attributeId = $attributeIds[$code] ?? 0;

                if ($attributeId > 0 && !isset($membership[$setId][$attributeId])) {
                    $errors[] = (string) __(
                        'Row %1: "%2" is not in the attribute set "%3", so Magento would ignore it. Add the attribute to that set in Stores > Attributes > Attribute Set, then import again.',
                        $rowNumber,
                        $code,
                        $setNames[$setId] ?? (string) $setId
                    );
                }
            }
        }

        return $errors;
    }

    /**
     * @param string[] $codes
     * @return array<string, int>
     */
    private function attributeIds(array $codes): array
    {
        $ids = [];

        foreach ($codes as $code) {
            $id = (int) $this->eavConfig->getAttribute(Product::ENTITY, $code)->getId();

            if ($id > 0) {
                $ids[$code] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return array<int, string> product attribute set id => name
     */
    private function setNames(): array
    {
        $connection = $this->resource->getConnection();
        $entityTypeId = (int) $this->eavConfig->getEntityType(Product::ENTITY)->getId();

        return array_map('strval', $connection->fetchPairs(
            $connection->select()
                ->from($this->resource->getTableName('eav_attribute_set'), ['attribute_set_id', 'attribute_set_name'])
                ->where('entity_type_id = ?', $entityTypeId)
        ));
    }

    /**
     * @param int[] $productIds
     * @return array<int, int> product id => attribute set id
     */
    private function storedSets(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));

        if ($productIds === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $sets = [];

        foreach (array_chunk($productIds, 1000) as $chunk) {
            $pairs = $connection->fetchPairs(
                $connection->select()
                    ->from($this->resource->getTableName('catalog_product_entity'), ['entity_id', 'attribute_set_id'])
                    ->where('entity_id IN (?)', $chunk)
            );

            foreach ($pairs as $productId => $setId) {
                $sets[(int) $productId] = (int) $setId;
            }
        }

        return $sets;
    }

    /**
     * @param int[] $setIds
     * @param int[] $attributeIds
     * @return array<int, array<int, true>> set id => attribute id => true
     */
    private function membership(array $setIds, array $attributeIds): array
    {
        if ($setIds === [] || $attributeIds === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName('eav_entity_attribute'), ['attribute_set_id', 'attribute_id'])
                ->where('attribute_set_id IN (?)', $setIds)
                ->where('attribute_id IN (?)', $attributeIds)
        );

        $membership = [];

        foreach ($rows as $row) {
            $membership[(int) $row['attribute_set_id']][(int) $row['attribute_id']] = true;
        }

        return $membership;
    }
}
