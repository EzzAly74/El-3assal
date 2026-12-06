<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Indexer\Price;

use Magento\Catalog\Model\ResourceModel\Product\Indexer\Price\IndexTableStructure;
use Magento\Catalog\Model\ResourceModel\Product\Indexer\Price\PriceModifierInterface;
use Magento\Catalog\Model\ResourceModel\Product\Indexer\Price\Query\JoinAttributeProcessor;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Spartrak\B2bPricing\Model\Price\Audience;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Price\Calculator;
use Spartrak\B2bPricing\Model\Price\PricedProductTypes;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory as TierCollectionFactory;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;
use Spartrak\B2bPricing\Model\Tier\Exclusions;

/**
 * Writes the B2B prices into catalog_product_index_price.
 *
 * WHY THIS IS THE WHOLE POINT OF THE FEATURE
 * ==========================================
 * That table is keyed by (entity_id, customer_group_id, website_id) and it is
 * what price sorting, the layered-navigation price filter, the price facet
 * handed to OpenSearch and every product card's min/max price read. A B2B
 * price computed anywhere else would leave a gold distributor SORTING and
 * FILTERING on retail prices — wrong results, not a wrong label — and would
 * add a per-product PHP calculation to every listing. Here, it costs two
 * set-based UPDATEs per reindex and nothing at all per request.
 *
 * WHERE IT HOOKS IN
 * =================
 * PriceModifierInterface, registered in etc/di.xml into BasePriceModifier and
 * PriceInterface — the two collection points Magento_CatalogRule registers
 * its own modifier into (vendor/magento/module-catalog-rule/etc/di.xml:130-143).
 *
 * This module sequences after Magento_CatalogRule, so this modifier runs
 * AFTER the catalog-rule one and overwrites its work for B2B groups. That is
 * the intended behaviour and it is deterministic, which the alternative is
 * not: you cannot declare "load before" in Magento, so a rule-then-B2B order
 * could not be guaranteed. The consequence is worth stating plainly —
 * **catalog price rules do not reach B2B customer groups**. Contract pricing
 * must not be movable by a retail promotion, and a B2B discount that depends
 * on which module happened to load first is not a price anyone can audit.
 *
 * ONE UPDATE PER AUDIENCE, NOT PER GROUP
 * ======================================
 * The tier percentage comes from a LEFT JOIN to spartrak_b2b_tier on that
 * audience's own group column, so the base group (no matching tier row) gets
 * IFNULL(…, 0) and every tier group gets its own figure — in the same
 * statement. Fourteen customer groups therefore cost two UPDATEs, not
 * fourteen, and the discount is read from the real table rather than baked
 * into generated SQL.
 *
 * WHY SIMPLE, VIRTUAL AND DOWNLOADABLE ONLY
 * =========================================
 * BasePriceModifier is also invoked by the configurable, bundle and
 * downloadable indexers. A composite product's index row is AGGREGATED from
 * its children's rows, which this modifier has already repriced —
 * Magento\Catalog\Model\Product\Type::getTypesByPriority() indexes every
 * non-composite type before any composite one — so discounting the parent as
 * well would apply the tier percentage twice. Restricting by type_id keeps
 * the rule "apply the discount exactly once, to the row that owns a price".
 */
class B2bPriceModifier implements PriceModifierInterface
{
    /**
     * MySQL's maximum unsigned bigint, used as "no value" inside LEAST() so a
     * missing special or tier price can never win. Magento's own
     * BaseFinalPrice uses the same literal for the same reason.
     */
    private const NO_VALUE = '~0';

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly JoinAttributeProcessor $joinAttributeProcessor,
        private readonly AudienceGroups $audienceGroups,
        private readonly TierCollectionFactory $tierCollectionFactory,
        private readonly Exclusions $exclusions,
        private readonly string $connectionName = 'indexer'
    ) {
    }

    /**
     * @inheritDoc
     */
    public function modifyPrice(IndexTableStructure $priceTable, array $entityIds = []): void
    {
        foreach (Audience::all() as $accountType) {
            $groupIds = $this->audienceGroups->groupIdsFor($accountType);

            if ($groupIds === []) {
                // No base group and no tier for this audience: nothing in the
                // index belongs to it, and an IN () with an empty list is a
                // syntax error rather than a no-op.
                continue;
            }

            $this->repriceAudience($priceTable, $accountType, $groupIds, $entityIds);
            $this->undiscountExclusions($priceTable, $accountType, $entityIds);
        }
    }

    /**
     * Put the excluded products back to their undiscounted price.
     *
     * WHY A SECOND PASS RATHER THAN A CONDITION IN THE FIRST
     * ======================================================
     * The exclusion test is "is this product in one of these categories, or
     * one of their descendants?" — and the descendants only exist as a path
     * string. Expressed inside the main UPDATE it becomes a correlated
     * subquery with a LIKE, evaluated per product per group; expressed here
     * it is an id list the service has already expanded, and the statement
     * runs only for the tiers that exclude anything at all.
     *
     * Re-running the same builder with the discount forced to zero also
     * means an excluded row is recomputed by exactly the same expression as
     * every other row, rather than by a second formula that could drift.
     *
     * @param int[] $entityIds
     */
    private function undiscountExclusions(
        IndexTableStructure $priceTable,
        string $accountType,
        array $entityIds
    ): void {
        $tiers = $this->tierCollectionFactory->create();
        $tiers->addActiveFilter();

        foreach ($tiers as $tier) {
            if ($tier->getDiscountPercent() <= 0.0) {
                continue;
            }

            $groupId = $tier->getGroupIdFor($accountType);
            $condition = $groupId === null
                ? null
                : $this->exclusionCondition((int) $tier->getId(), $priceTable);

            if ($condition === null) {
                continue;
            }

            $this->repriceAudience($priceTable, $accountType, [$groupId], $entityIds, 0.0, $condition);
        }
    }

    /**
     * The SQL for "this tier does not discount this product", or null when
     * the tier excludes nothing.
     */
    private function exclusionCondition(int $tierId, IndexTableStructure $priceTable): ?string
    {
        $connection = $this->connection();
        $entityField = 'i.' . $priceTable->getEntityField();

        $clauses = [];

        $productIds = $this->exclusions->productIdsFor($tierId);
        if ($productIds !== []) {
            $clauses[] = $connection->quoteInto(
                $entityField . ' IN (?)',
                $productIds,
                \Zend_Db::INT_TYPE
            );
        }

        // Already expanded to include descendants, and held for the request
        // by the service — this modifier is called once per audience and
        // would otherwise re-expand the same branch each time.
        $categoryIds = $this->exclusions->expandedCategoryIdsFor($tierId);
        if ($categoryIds !== []) {
            $clauses[] = sprintf(
                'EXISTS (SELECT 1 FROM %s ccpx WHERE ccpx.product_id = %s AND %s)',
                $this->table('catalog_category_product'),
                $entityField,
                $connection->quoteInto('ccpx.category_id IN (?)', $categoryIds, \Zend_Db::INT_TYPE)
            );
        }

        return $clauses === [] ? null : '(' . implode(' OR ', $clauses) . ')';
    }

    /**
     * @param int[] $groupIds
     * @param int[] $entityIds
     * @param float|null $discountOverride forces the tier percentage, used by
     *        the exclusion pass to recompute a row without it
     * @param string|null $extraCondition further narrows which rows are
     *        rewritten
     */
    private function repriceAudience(
        IndexTableStructure $priceTable,
        string $accountType,
        array $groupIds,
        array $entityIds,
        ?float $discountOverride = null,
        ?string $extraCondition = null
    ): void {
        $connection = $this->connection();
        $select = $connection->select();

        $select->join(
            ['e' => $this->table('catalog_product_entity')],
            'e.entity_id = i.' . $priceTable->getEntityField(),
            []
        );
        // Carries website_date (today, in the website's timezone) and
        // default_store_id, which JoinAttributeProcessor needs to resolve a
        // website-scoped attribute. Both aliases are named `e` and `cwd`
        // precisely because that processor hard-codes those names.
        $select->join(
            ['cwd' => $this->table('catalog_product_index_website')],
            'cwd.website_id = i.' . $priceTable->getWebsiteField(),
            []
        );
        $select->joinLeft(
            ['t' => $this->table(TierAssignment::TABLE_TIER)],
            't.' . Audience::tierGroupColumn($accountType) . ' = i.' . $priceTable->getCustomerGroupField()
            . ' AND t.is_active = 1',
            []
        );

        $b2bPrice = (string) $this->joinAttributeProcessor->process(
            $select,
            Audience::priceAttribute($accountType)
        );
        $retailPrice = (string) $this->joinAttributeProcessor->process($select, 'price');
        $retailSpecial = $this->activeRetailSpecial($select);

        $original = (string) $connection->getIfNullSql($retailPrice, 0);

        // THE REFERENCE, for the index's original-price column: the audience
        // price when the product has one below the list price, otherwise the
        // list price — what Model\Price\Projector writes into `price` at
        // runtime (Calculator::reference()). Figma's B2B frames strike the
        // business price under a tier and show it alone without one, so the
        // list price is not this audience's regular price.
        $reference = (string) $connection->getCheckSql(
            sprintf('%1$s IS NOT NULL AND %1$s > 0 AND %1$s < %2$s', $b2bPrice, $original),
            $b2bPrice,
            $original
        );

        // AN AUDIENCE PRICE *IS* THAT AUDIENCE'S SPECIAL, and it REPLACES the
        // retail offer rather than competing with it: a price negotiated with
        // a distributor must not be moved by a promotion aimed at the public.
        // With no audience price the business account simply shops on retail
        // terms, special included.
        $special = (string) $connection->getCheckSql(
            $b2bPrice . ' IS NOT NULL',
            $b2bPrice,
            $retailSpecial
        );

        // LEAST rather than "take the special": an audience price ABOVE the
        // list price is a mis-key, and honouring it would charge a business
        // account more than the public pays.
        // Model\Price\Calculator::effective() drops it for the same reason.
        $effective = $connection->getLeastSql([$original, $special]);

        // The tier percentage is the LAST step, so it compounds on a special
        // rather than competing with it — the client's rule, and the same
        // order Model\Price\Calculator applies in PHP.
        $discount = $discountOverride !== null
            ? (string) $discountOverride
            : (string) $connection->getIfNullSql('t.discount_percent', '0');
        $discounted = sprintf(
            'ROUND(%s * (1 - %s / 100), %d)',
            $effective,
            $discount,
            Calculator::SCALE
        );

        // A quantity tier price set on this very group is an admin's explicit
        // decision about this product, so it stays as a floor. It is NOT
        // discounted again: Magento applies it after the special at runtime,
        // and the index has to agree.
        $final = $connection->getLeastSql([
            $discounted,
            $connection->getIfNullSql('i.' . $priceTable->getTierPriceField(), self::NO_VALUE),
        ]);

        $select->where('e.type_id IN (?)', PricedProductTypes::all());
        $select->where('i.' . $priceTable->getCustomerGroupField() . ' IN (?)', $groupIds, \Zend_Db::INT_TYPE);

        if ($entityIds) {
            $select->where('i.' . $priceTable->getEntityField() . ' IN (?)', $entityIds, \Zend_Db::INT_TYPE);
        }

        if ($extraCondition !== null) {
            $select->where($extraCondition);
        }

        $select->columns([
            $priceTable->getOriginalPriceField() => $reference,
            $priceTable->getFinalPriceField() => $final,
            $priceTable->getMinPriceField() => $final,
            $priceTable->getMaxPriceField() => $final,
        ]);

        $connection->query(
            $connection->updateFromSelect($select, ['i' => $priceTable->getTableName()])
        );
    }

    /**
     * The RETAIL special price when its window is open, or "no value" when it
     * is not — so LEAST() falls through to the list price.
     *
     * Only the retail special has a window. A B2B price is a negotiated net
     * figure with no schedule, which is the whole reason this feature carries
     * two extra attributes rather than eight; see Model\Price\Audience.
     *
     * The window is compared against cwd.website_date rather than NOW(): the
     * index is built once for a website whose timezone may not be the
     * server's, and Magento's own BaseFinalPrice compares the same way.
     */
    private function activeRetailSpecial(Select $select): string
    {
        $connection = $this->connection();

        $special = (string) $this->joinAttributeProcessor->process($select, 'special_price');
        $from = (string) $this->joinAttributeProcessor->process($select, 'special_from_date');
        $to = (string) $this->joinAttributeProcessor->process($select, 'special_to_date');

        $fromDate = $connection->getDatePartSql($from);
        $toDate = $connection->getDatePartSql($to);

        return (string) $connection->getCheckSql(
            sprintf(
                '%s IS NOT NULL AND (%s IS NULL OR %s <= cwd.website_date) AND (%s IS NULL OR %s >= cwd.website_date)',
                $special,
                $from,
                $fromDate,
                $to,
                $toDate
            ),
            $special,
            self::NO_VALUE
        );
    }

    private function connection(): AdapterInterface
    {
        return $this->resourceConnection->getConnection($this->connectionName);
    }

    private function table(string $name): string
    {
        return $this->resourceConnection->getTableName($name, $this->connectionName);
    }
}
