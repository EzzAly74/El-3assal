<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Reads and writes spartrak_brand_model. Every statement is a single indexed
 * query; the write is one transaction (delete the brands' rows, insert the new
 * set in one multi-row INSERT).
 */
class BrandModelLink
{
    public const TABLE = 'spartrak_brand_model';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @return int[]
     */
    public function getModelIds(int $brandOptionId): array
    {
        $connection = $this->resource->getConnection();

        return array_map('intval', $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['model_option_id'])
                ->where('brand_option_id = ?', $brandOptionId)
                ->order('model_option_id ASC')
        ));
    }

    /**
     * @param int[] $modelOptionIds
     * @return array<int, int[]> model option id => brand option ids
     */
    public function getBrandIdsForModels(array $modelOptionIds): array
    {
        $modelOptionIds = array_values(array_unique(array_filter(array_map('intval', $modelOptionIds))));

        if ($modelOptionIds === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['model_option_id', 'brand_option_id'])
                ->where('model_option_id IN (?)', $modelOptionIds)
                ->order('brand_option_id ASC')
        );

        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row['model_option_id']][] = (int) $row['brand_option_id'];
        }

        return $map;
    }

    /**
     * @return array<int, int[]> brand option id => model option ids
     */
    public function getAll(): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['brand_option_id', 'model_option_id'])
                ->order(['brand_option_id ASC', 'model_option_id ASC'])
        );

        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row['brand_option_id']][] = (int) $row['model_option_id'];
        }

        return $map;
    }

    /**
     * @param array<int, int[]> $modelIdsByBrand
     */
    public function replace(array $modelIdsByBrand): void
    {
        if ($modelIdsByBrand === []) {
            return;
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $rows = [];

        foreach ($modelIdsByBrand as $brandId => $modelIds) {
            foreach (array_unique($modelIds) as $modelId) {
                $rows[] = ['brand_option_id' => (int) $brandId, 'model_option_id' => (int) $modelId];
            }
        }

        $connection->beginTransaction();

        try {
            $connection->delete($table, ['brand_option_id IN (?)' => array_map('intval', array_keys($modelIdsByBrand))]);

            foreach (array_chunk($rows, 1000) as $chunk) {
                $connection->insertMultiple($table, $chunk);
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    /**
     * Which of the given option ids really are options of this attribute.
     *
     * @param int[] $optionIds
     * @return int[]
     */
    public function filterOptionIds(int $attributeId, array $optionIds): array
    {
        $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds))));

        if ($optionIds === [] || $attributeId <= 0) {
            return [];
        }

        $connection = $this->resource->getConnection();

        return array_map('intval', $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName('eav_attribute_option'), ['option_id'])
                ->where('attribute_id = ?', $attributeId)
                ->where('option_id IN (?)', $optionIds)
        ));
    }
}
