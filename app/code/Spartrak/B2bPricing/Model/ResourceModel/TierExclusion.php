<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * The products and categories a tier's discount skips.
 *
 * WHY THERE IS NO ENTITY MODEL FOR AN EXCLUSION
 * =============================================
 * Nothing ever loads one exclusion by id, edits it and saves it back. The
 * unit of work is always a whole SET — "these are the categories tier gold
 * does not discount" — written from the tier form in one go. An AbstractModel
 * plus a collection would be ceremony around two link tables whose natural
 * key is the row itself.
 *
 * CATEGORY EXCLUSIONS INCLUDE DESCENDANTS
 * =======================================
 * An admin who excludes الفلاتر means the whole branch; the products are
 * assigned to its leaves, not to it. Magento's anchor rollup lives in
 * catalog_category_product_index_store{N}, whose name is store-specific and
 * so unusable from a price-index query that runs per website. Expanding the
 * branch from catalog_category_entity.path instead is one small query against
 * a table with a few hundred rows, and the result is a plain id list that
 * both the SQL and the PHP side can join on — indexed, no LIKE at the point
 * it matters.
 */
class TierExclusion
{
    public const TABLE_PRODUCT = 'spartrak_b2b_tier_excluded_product';

    public const TABLE_CATEGORY = 'spartrak_b2b_tier_excluded_category';

    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @return int[]
     */
    public function productIdsFor(int $tierId): array
    {
        return $this->ids(self::TABLE_PRODUCT, 'product_id', $tierId);
    }

    /**
     * The categories an admin picked, NOT their descendants — this is what
     * the tier form has to show back.
     *
     * @return int[]
     */
    public function categoryIdsFor(int $tierId): array
    {
        return $this->ids(self::TABLE_CATEGORY, 'category_id', $tierId);
    }

    /**
     * @param int[] $productIds
     */
    public function replaceProducts(int $tierId, array $productIds): void
    {
        $this->replace(self::TABLE_PRODUCT, 'product_id', $tierId, $productIds);
    }

    /**
     * @param int[] $categoryIds
     */
    public function replaceCategories(int $tierId, array $categoryIds): void
    {
        $this->replace(self::TABLE_CATEGORY, 'category_id', $tierId, $categoryIds);
    }

    /**
     * Tier ids that exclude anything at all, so the index modifier can skip
     * the extra statement for every tier that does not.
     *
     * @return int[]
     */
    public function tierIdsWithExclusions(): array
    {
        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select()
            ->from(['p' => $this->table(self::TABLE_PRODUCT)], ['tier_id'])
            ->union(
                [
                    $connection->select()->from(
                        ['c' => $this->table(self::TABLE_CATEGORY)],
                        ['tier_id']
                    ),
                ]
            );

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * The excluded categories of a tier, plus every category beneath them.
     *
     * @return int[]
     */
    public function expandedCategoryIdsFor(int $tierId): array
    {
        $picked = $this->categoryIdsFor($tierId);

        if ($picked === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('catalog_category_entity');

        $paths = $connection->fetchCol(
            $connection->select()->from($table, ['path'])->where('entity_id IN (?)', $picked, \Zend_Db::INT_TYPE)
        );

        $select = $connection->select()->from($table, ['entity_id']);
        $conditions = [$connection->quoteInto('entity_id IN (?)', $picked, \Zend_Db::INT_TYPE)];

        foreach ($paths as $path) {
            // The trailing slash is what stops path "1/2/34" from also
            // matching "1/2/345".
            $conditions[] = $connection->quoteInto('path LIKE ?', $path . '/%');
        }

        $select->where(implode(' OR ', $conditions));

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Which of these products does this tier's discount skip?
     *
     * One query, bounded by the page of products the caller is rendering —
     * rather than loading the tier's whole excluded set, which on a catalogue
     * of 8,908 SKUs could be thousands of ids held in memory for a page that
     * shows thirty.
     *
     * @param int[] $productIds
     * @param int[] $expandedCategoryIds already expanded by the caller, which
     *        holds it for the request instead of re-expanding per page
     * @return int[]
     */
    public function excludedAmong(int $tierId, array $productIds, array $expandedCategoryIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();

        $direct = $connection->select()
            ->from(['x' => $this->table(self::TABLE_PRODUCT)], ['product_id'])
            ->where('x.tier_id = ?', $tierId)
            ->where('x.product_id IN (?)', $productIds, \Zend_Db::INT_TYPE);

        if ($expandedCategoryIds === []) {
            return array_map('intval', $connection->fetchCol($direct));
        }

        $viaCategory = $connection->select()
            ->from(
                ['ccp' => $this->resourceConnection->getTableName('catalog_category_product')],
                ['product_id']
            )
            ->where('ccp.product_id IN (?)', $productIds, \Zend_Db::INT_TYPE)
            ->where('ccp.category_id IN (?)', $expandedCategoryIds, \Zend_Db::INT_TYPE);

        return array_map('intval', $connection->fetchCol($direct->union([$viaCategory])));
    }

    /**
     * @return int[]
     */
    private function ids(string $table, string $column, int $tierId): array
    {
        $connection = $this->resourceConnection->getConnection();

        return array_map(
            'intval',
            $connection->fetchCol(
                $connection->select()
                    ->from($this->table($table), [$column])
                    ->where('tier_id = ?', $tierId)
            )
        );
    }

    /**
     * Delete-then-insert rather than a diff: the set is small, it arrives
     * whole from the form, and a diff would be more code for the same two
     * statements.
     *
     * @param int[] $ids
     */
    private function replace(string $table, string $column, int $tierId, array $ids): void
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->table($table);

        $connection->delete($tableName, ['tier_id = ?' => $tierId]);

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return;
        }

        $connection->insertArray(
            $tableName,
            ['tier_id', $column],
            array_map(static fn (int $id): array => [$tierId, $id], $ids)
        );
    }

    private function table(string $name): string
    {
        return $this->resourceConnection->getTableName($name);
    }
}
