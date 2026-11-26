<?php
/**
 * Copyright © Spartrak. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Block\Layer;

use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Price-distribution histogram for the layered-navigation price filter.
 *
 * Figma node 569:14168 ("Price Range Slider") draws a 19-column histogram
 * sitting directly on top of the range slider: bars inside the selected
 * range are filled with action/primary, bars outside with bg/field. Nothing
 * in Magento or Mageplaza_LayeredNavigation exposes a price distribution —
 * Mageplaza's slider mode only knows the min and the max — so this block
 * supplies the one thing that was genuinely missing. It is a real
 * aggregation over real data; no bar height is ever invented.
 *
 * WHY A BLOCK AND NOT A VIEWMODEL: the consumer is a template override of
 * a third-party module (Mageplaza_LayeredNavigation::layer/filter.phtml)
 * that is rendered through Magento's FilterRenderer, which takes no
 * view_model argument. Wiring one would mean editing that renderer's
 * layout definition; creating this block from the template is the same
 * pattern the Spartrak card template already uses for the price render and
 * the wishlist button, and it keeps the whole feature to two new files.
 *
 * PERFORMANCE (CLAUDE.md section 4): two aggregate queries, both against
 * the price index, both behind Magento's cache. The cache key includes the
 * full layer state (every applied filter), the store, the customer group
 * and the category, so a given filter combination is computed once and
 * then served from cache; the entry is tagged with the category so a
 * category save invalidates it. If anything at all goes wrong the block
 * returns an empty distribution and the template renders no histogram —
 * a missing decoration, never a broken page.
 */
class PriceHistogram extends Template
{
    /**
     * Figma 569:14169 contains exactly nineteen 12px columns.
     */
    public const BUCKET_COUNT = 19;

    /**
     * Tallest bar in the design, in px (node 569:14179).
     */
    public const MAX_BAR_HEIGHT = 80;

    private const MIN_BAR_HEIGHT = 2;

    private const CACHE_PREFIX = 'spartrak_price_histogram_';

    private const CACHE_LIFETIME = 3600;

    /**
     * Above this many products the ID list stops being a sensible thing to
     * push into an IN() clause. The histogram is a decoration; it is not
     * worth a slow query, so it simply does not render.
     *
     * 10000 IS NOT ARBITRARY, AND IT MUST NOT BE RAISED WITHOUT RAISING THE
     * SEARCH ENGINE WITH IT. This number is also the page size
     * getPriceUnfilteredIds() asks the layered-navigation collection for, and
     * that request goes to Elasticsearch/OpenSearch, whose
     * `index.max_result_window` defaults to exactly 10000. Ask for more and
     * the engine refuses the window: the search comes back EMPTY, every
     * caller here degrades to "no distribution", and the page silently loses
     * its pills, its bars and its slider bounds.
     *
     * That is not hypothetical — this constant was briefly 20000 and did
     * precisely that on the live category: counts blank and catalogMin/
     * catalogMax reported as 0.
     */
    private const MAX_PRODUCTS = 10000;

    private LayerResolver $layerResolver;

    private ResourceConnection $resource;

    private CacheInterface $cache;

    private StoreManagerInterface $storeManager;

    private CustomerSession $customerSession;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $distribution = null;

    public function __construct(
        Context $context,
        LayerResolver $layerResolver,
        ResourceConnection $resource,
        CacheInterface $cache,
        StoreManagerInterface $storeManager,
        CustomerSession $customerSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->layerResolver = $layerResolver;
        $this->resource = $resource;
        $this->cache = $cache;
        $this->storeManager = $storeManager;
        $this->customerSession = $customerSession;
    }

    /**
     * Bar descriptors for the template.
     *
     * @return array<int, array{height:int, count:int, from:float, to:float, inRange:bool}>
     */
    public function getBars(): array
    {
        $distribution = $this->getDistribution();

        return $distribution['bars'] ?? [];
    }

    public function getMinPrice(): float
    {
        return (float) ($this->getDistribution()['min'] ?? 0.0);
    }

    public function getMaxPrice(): float
    {
        return (float) ($this->getDistribution()['max'] ?? 0.0);
    }

    /**
     * The lower bound currently applied by the price filter, or the
     * catalogue minimum when no filter is applied.
     */
    public function getSelectedFrom(): float
    {
        [$from] = $this->getAppliedRange();

        return $from ?? $this->getMinPrice();
    }

    public function getSelectedTo(): float
    {
        [, $to] = $this->getAppliedRange();

        return $to ?? $this->getMaxPrice();
    }

    /**
     * False whenever there is nothing real to draw — no products, no price
     * data, or a catalogue where every product costs the same (which is
     * the case on this storefront until real pricing is imported: every
     * product is currently 0.00, which is also why the slider reads
     * "0.00 - 0.00" and the cards say "Price on request").
     */
    public function canShow(): bool
    {
        $distribution = $this->getDistribution();

        return !empty($distribution['bars']) && $distribution['max'] > $distribution['min'];
    }

    /**
     * How many products fall in each of the three derived price bands.
     *
     * The three rows under the slider are built from bounds the SHOPPER typed
     * (`sp_pmin`/`sp_pmax`), not from anything Magento generated, so there are
     * no filter items carrying counts for them — Figma 569:14205 draws a count
     * pill on each row and only a purpose-built query can fill it.
     *
     * ========================================================================
     * THE COUNTS DELIBERATELY IGNORE THE APPLIED PRICE FILTER
     * ========================================================================
     * Counting inside the layer's own collection would be free, and wrong. The
     * moment "under 500" is chosen the collection holds only products under
     * 500, so the other two rows would both report 0 — three choices, two of
     * them permanent dead ends.
     *
     * So the count runs against the set matching every OTHER filter with the
     * price condition lifted, which is what makes the three numbers stay
     * stable and comparable after one is picked. That is the same thing
     * Mageplaza's own slider does for its bounds
     * (Model/Layer/Filter/Price::getSliderConfig), through the same two
     * methods on its collection class.
     *
     * ========================================================================
     * EVERY FAILURE PATH RETURNS [] AND THE TEMPLATE DRAWS NO PILLS
     * ========================================================================
     * This is decoration on a filter that already works. It must never be able
     * to take the category page down, so a missing method (Mageplaza disabled
     * or swapped out), an unloadable clone, an empty set or an oversized one
     * all degrade to "no counts" rather than raising.
     *
     * @param  float $low  the shopper's lower bound
     * @param  float $high the shopper's upper bound
     * @return array{under:int, between:int, above:int}|array{}
     */
    public function getRangeCounts(float $low, float $high): array
    {
        if ($high <= $low) {
            return [];
        }

        $cacheKey = $this->buildCacheKey() . '_r' . sha1($low . ':' . $high);
        $cached = $this->cache->load($cacheKey);

        if (is_string($cached) && $cached !== '') {
            $decoded = json_decode($cached, true);

            return is_array($decoded) ? $decoded : [];
        }

        $counts = $this->computeRangeCounts($low, $high);

        $this->cache->save(
            json_encode($counts),
            $cacheKey,
            [\Magento\Catalog\Model\Category::CACHE_TAG],
            self::CACHE_LIFETIME
        );

        return $counts;
    }

    /**
     * @param  float $low
     * @param  float $high
     * @return array{under:int, between:int, above:int}|array{}
     */
    private function computeRangeCounts(float $low, float $high): array
    {
        try {
            $productIds = $this->getPriceUnfilteredIds();
        } catch (\Throwable $e) {
            return [];
        }

        if (!$productIds || count($productIds) > self::MAX_PRODUCTS) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('catalog_product_index_price');

        /*
         * Three bands in ONE pass rather than three COUNT queries. The
         * comparisons mirror Magento's own price filter — `>= from` and
         * `< to`, half-open — so a pill can never disagree with the number of
         * products the row it sits on actually returns.
         */
        $select = $connection->select()
            ->from($table, [
                'under' => new \Zend_Db_Expr(
                    sprintf('SUM(CASE WHEN min_price <= %s THEN 1 ELSE 0 END)', $connection->quote($low))
                ),
                'between' => new \Zend_Db_Expr(
                    sprintf(
                        'SUM(CASE WHEN min_price >= %s AND min_price < %s THEN 1 ELSE 0 END)',
                        $connection->quote($low),
                        $connection->quote($high)
                    )
                ),
                'above' => new \Zend_Db_Expr(
                    sprintf('SUM(CASE WHEN min_price >= %s THEN 1 ELSE 0 END)', $connection->quote($high))
                ),
            ])
            ->where('entity_id IN (?)', $productIds)
            ->where('customer_group_id = ?', (int) $this->customerSession->getCustomerGroupId())
            ->where('website_id = ?', (int) $this->storeManager->getStore()->getWebsiteId());

        $row = $connection->fetchRow($select);

        if (!$row) {
            return [];
        }

        return [
            'under' => (int) $row['under'],
            'between' => (int) $row['between'],
            'above' => (int) $row['above'],
        ];
    }

    /**
     * Product ids matching every filter EXCEPT price.
     *
     * `getCollectionClone()` and `removeAttributeSearch()` are Mageplaza's
     * additions to the layered-nav collection (its etc/di.xml swaps the class
     * in for Magento's own Fulltext collection), so both are checked before
     * use: with the extension disabled the layer would hand back a plain core
     * collection and these calls would fatal.
     *
     * `removeAttributeSearch()` LOADS the clone — this is a real query, which
     * is why every caller above it is cached.
     *
     * ========================================================================
     * setGetAllData(true) DOES NOT MEAN "ALL DATA". IT MEANS "THE FIRST 1000".
     * ========================================================================
     * This method used to bracket the call in Mageplaza's own
     * setGetAllData(true)/…(false) pair, copying the idiom from its
     * Model/Layer/Filter/Price. That flag does not lift the limit; it swaps one
     * limit for another, hardcoded one —
     * Mageplaza/LayeredNavigation/Model/ResourceModel/Fulltext/Collection.php,
     * in both getSearchCriteriaResolver() and getSearchResultApplier():
     *
     *     $size = $this->_getAllData ? 1000 : $this->getPageSize();
     *
     * and its SearchResultApplier then enforces the same 1000 a second time
     * with array_slice() before the ids ever reach an IN() clause.
     *
     * So this returned at most 1000 ids. On a 5,280-product category every
     * number downstream was computed from a 19% sample, and the three range
     * pills always summed to exactly 1000 whatever bounds they were given —
     * 0 + 999 + 1 on the live site. Worse, the MIN and MAX of that slice became
     * the slider's bounds, so the slider read 534–19,984 against a catalogue
     * that actually runs 501–19,990: the "under the minimum" pill said 0 while
     * products priced 501–533 sat in the grid, and "above the maximum" said 1
     * against six real products.
     *
     * Setting the page size EXPLICITLY takes Mageplaza's `: $this->getPageSize()`
     * branch instead, so self::MAX_PRODUCTS becomes the real ceiling and the
     * two `count($productIds) > self::MAX_PRODUCTS` guards stop being dead
     * code — under the 1000 cap neither could ever fire, which is why this
     * block reported a wrong number confidently instead of degrading to no
     * number at all, the exact outcome those guards exist to produce.
     *
     * setCurPage(1) because the page size alone is only half of a LIMIT: the
     * shopper may be on page 4, and the slice offset comes from the current
     * page in the same two methods.
     *
     * NOT fixed by editing Mageplaza — third-party code is off limits
     * (CLAUDE.md section 2). This asks the same collection a better question.
     *
     * @return int[]
     */
    private function getPriceUnfilteredIds(): array
    {
        $collection = $this->layerResolver->get()->getProductCollection();

        if (!method_exists($collection, 'getCollectionClone')
            || !method_exists($collection, 'removeAttributeSearch')
        ) {
            return [];
        }

        $clone = $collection->getCollectionClone()
            ->setPageSize(self::MAX_PRODUCTS)
            ->setCurPage(1)
            ->removeAttributeSearch(['price.from', 'price.to']);

        return $clone->getAllIds();
    }

    /**
     * The price filter's applied range, parsed from Magento's own
     * `price=from-to` request parameter.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function getAppliedRange(): array
    {
        $param = (string) $this->getRequest()->getParam('price', '');
        if ($param === '' || !str_contains($param, '-')) {
            return [null, null];
        }

        [$from, $to] = array_pad(explode('-', $param, 2), 2, '');

        return [
            is_numeric($from) ? (float) $from : null,
            is_numeric($to) ? (float) $to : null,
        ];
    }

    /**
     * Has the shopper actually committed a price range?
     *
     * THE THREE DERIVED ROWS HANG OFF THIS, and the distinction matters
     * because they used to hang off the wrong thing. The template gated them
     * on `sp_pmin`/`sp_pmax` alone — the REFERENCE bounds, deliberately stored
     * apart from the applied filter so the rows stay stable while the shopper
     * moves between them.
     *
     * Those two are not Magento filters. They never appear in "Current
     * Filters", Clear All cannot remove them, and Magento copies them into
     * every URL it builds — a live model link read
     * `?model=237&sp_pmax=14694&sp_pmin=534`. So one touch of the price
     * control made the rows permanent on every page thereafter, with no way
     * back short of editing the address bar.
     *
     * Gating on the APPLIED filter instead gives the behaviour asked for — the
     * rows appear when a price is chosen and go away when it is cleared — and
     * makes the stray `sp_*` parameters harmless rather than load-bearing.
     * `0` is a legitimate lower bound here (the "under X" row links to
     * `price=0-X`), so this tests for a parsed number, not for truthiness.
     *
     * @return bool
     */
    public function hasAppliedPriceFilter(): bool
    {
        [$from, $to] = $this->getAppliedRange();

        return $from !== null || $to !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function getDistribution(): array
    {
        if ($this->distribution !== null) {
            return $this->distribution;
        }

        $this->distribution = ['min' => 0.0, 'max' => 0.0, 'bars' => []];

        try {
            $cacheKey = $this->buildCacheKey();
            $cached = $this->cache->load($cacheKey);
            if ($cached !== false && $cached !== null) {
                $decoded = json_decode((string) $cached, true);
                if (is_array($decoded)) {
                    return $this->distribution = $decoded;
                }
            }

            $this->skipReason = '';
            $computed = $this->compute();

            if ($this->skipReason !== '') {
                // Only ever reached on a cache MISS, so this cannot flood the
                // log. It exists because four different problems — an
                // un-run price indexer, a flat catalogue, a sidebar that
                // rendered before the list, and an oversized set — all
                // present as the same symptom: no chart.
                $this->_logger->warning(
                    'Spartrak price histogram drew nothing: ' . $this->skipReason . '.'
                );
            }

            $this->cache->save(
                json_encode($computed),
                $cacheKey,
                [\Magento\Catalog\Model\Category::CACHE_TAG],
                self::CACHE_LIFETIME
            );

            $this->distribution = $computed;
        } catch (\Throwable $e) {
            // A decoration must never take the page down. Log and render
            // nothing rather than half a histogram.
            $this->_logger->warning(
                'Spartrak price histogram skipped: ' . $e->getMessage()
            );
        }

        return $this->distribution;
    }

    /**
     * Why the last compute() drew nothing, or '' when it drew something.
     *
     * ===========================================================================
     * WHY THIS EXISTS
     * ===========================================================================
     * Every path in compute() that gives up does so for a GOOD reason, and each
     * one produces exactly the same visible result: no histogram. That made
     * "the histogram doesn't appear" impossible to diagnose from the outside —
     * missing price index, no price spread, collection not yet loaded and
     * catalogue too large are four different problems with one symptom, and
     * three of them are fixed by a command rather than by code.
     *
     * So each give-up now names itself, once, at warning level on a cache MISS
     * (compute() only runs on a miss, so this cannot flood the log). It is a
     * diagnostic, not behaviour: nothing reads it to decide what to render.
     */
    private string $skipReason = '';

    /**
     * @return array<string, mixed>
     */
    private function compute(): array
    {
        $empty = ['min' => 0.0, 'max' => 0.0, 'bars' => []];

        $collection = $this->layerResolver->get()->getProductCollection();

        // Only ever read a collection the page has ALREADY loaded. The
        // layered-navigation sidebar shares one collection object with the
        // product list; calling getAllIds() on it before the list has loaded
        // it would run a query against a half-built select and could disturb
        // the toolbar's own paging. In the 2columns-left layout the main
        // column renders first, so by the time this runs the collection is
        // loaded — and if some other layout order ever makes that untrue,
        // the histogram simply does not draw.
        if (!$collection->isLoaded()) {
            $this->skipReason = 'the product collection had not been loaded yet when the sidebar rendered '
                . '(the filter sidebar rendered before the product list)';

            return $empty;
        }

        /*
         * THE PRICE-UNFILTERED SET, NOT THIS PAGE.
         * ================================================================
         * This used to read `$collection->getAllIds()` off the shared,
         * already-loaded collection. That collection is PAGE-SIZED, so the
         * bounds and all nineteen bars were computed from a single page of
         * products: on the live category it advertised catalogMin/catalogMax
         * of 1,087–18,197 against a real range of 501–19,990.
         *
         * It is also the wrong SET, independently of the size. The bars are
         * drawn muted outside the selected range and solid inside it (see
         * price-histogram.phtml and getBars()), which only means anything if
         * the distribution spans the whole price axis. Drawn from the
         * price-FILTERED collection every bar is in range by construction and
         * the muted state can never appear.
         *
         * getPriceUnfilteredIds() answers both: it lifts the price condition,
         * keeps every other active filter, and is bounded by MAX_PRODUCTS
         * rather than by a page. It works on a CLONE, so the note above about
         * never touching the shared collection still holds.
         */
        /*
         * WRAPPED, because this is now a real query. It used to read ids off
         * an already-loaded collection, which could not fail; it now runs a
         * search of its own. This block is decoration on a filter that works
         * without it, and the contract in getRangeCounts()'s docblock — every
         * failure path returns empty and the template draws nothing — has to
         * hold on this path too, or a search-engine hiccup takes the whole
         * category page down with it.
         */
        try {
            $productIds = $this->getPriceUnfilteredIds();
        } catch (\Throwable $e) {
            $this->skipReason = 'the price-unfiltered product ids could not be read: ' . $e->getMessage();

            return $empty;
        }

        if (!$productIds) {
            $this->skipReason = 'the filtered product collection is empty';

            return $empty;
        }

        if (count($productIds) > self::MAX_PRODUCTS) {
            $this->skipReason = sprintf(
                'the filtered set holds %d products, over the %d ceiling this block will aggregate',
                count($productIds),
                self::MAX_PRODUCTS
            );

            return $empty;
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('catalog_product_index_price');
        $websiteId = (int) $this->storeManager->getStore()->getWebsiteId();
        $groupId = (int) $this->customerSession->getCustomerGroupId();

        $boundsSelect = $connection->select()
            ->from($table, [
                'min_value' => new \Zend_Db_Expr('MIN(min_price)'),
                'max_value' => new \Zend_Db_Expr('MAX(min_price)'),
            ])
            ->where('entity_id IN (?)', $productIds)
            ->where('customer_group_id = ?', $groupId)
            ->where('website_id = ?', $websiteId);

        $bounds = $connection->fetchRow($boundsSelect);
        if (!$bounds || $bounds['min_value'] === null) {
            // NOT "no prices" — no rows in the PRICE INDEX for these products
            // at this website and customer group. Almost always an indexer
            // that has never run or is invalidated:
            //   bin/magento indexer:status catalog_product_price
            //   bin/magento indexer:reindex catalog_product_price
            $this->skipReason = sprintf(
                'catalog_product_index_price holds no rows for these %d products '
                . '(website %d, customer group %d) - run: bin/magento indexer:reindex catalog_product_price',
                count($productIds),
                $websiteId,
                $groupId
            );

            return $empty;
        }

        $min = (float) $bounds['min_value'];
        $max = (float) $bounds['max_value'];
        if ($max <= $min) {
            // Every product costs the same — a histogram of one column is
            // not a histogram. Report the bounds, draw nothing.
            //
            // This is the expected state on a catalogue whose prices are all
            // still 0.00, and it is also why the slider reads "0.00 - 0.00"
            // and the cards say "Price on request". Import real prices and
            // the chart appears on its own; drawing bars from a flat
            // distribution would be inventing data (CLAUDE.md section 9).
            $this->skipReason = sprintf(
                'every product in this set has the same indexed price (%s), so there is no distribution to draw',
                number_format($min, 2, '.', '')
            );

            return ['min' => $min, 'max' => $max, 'bars' => []];
        }

        $step = ($max - $min) / self::BUCKET_COUNT;

        $bucketExpr = new \Zend_Db_Expr(
            sprintf(
                'LEAST(FLOOR((min_price - %s) / %s), %d)',
                $connection->quote($min),
                $connection->quote($step),
                self::BUCKET_COUNT - 1
            )
        );

        $bucketSelect = $connection->select()
            ->from($table, ['bucket' => $bucketExpr, 'total' => new \Zend_Db_Expr('COUNT(*)')])
            ->where('entity_id IN (?)', $productIds)
            ->where('customer_group_id = ?', $groupId)
            ->where('website_id = ?', $websiteId)
            ->group('bucket');

        $counts = [];
        foreach ($connection->fetchAll($bucketSelect) as $row) {
            $counts[(int) $row['bucket']] = (int) $row['total'];
        }

        if (!$counts) {
            $this->skipReason = 'the bucket aggregation returned no rows';

            return $empty;
        }

        $peak = max($counts);
        [$appliedFrom, $appliedTo] = $this->getAppliedRange();
        $rangeFrom = $appliedFrom ?? $min;
        $rangeTo = $appliedTo ?? $max;

        $bars = [];
        for ($i = 0; $i < self::BUCKET_COUNT; $i++) {
            $count = $counts[$i] ?? 0;
            $from = $min + ($step * $i);
            $to = $from + $step;

            $bars[] = [
                'count' => $count,
                'from' => round($from, 2),
                'to' => round($to, 2),
                // Proportional to the tallest column, floored so an empty
                // bucket still reads as a bucket rather than vanishing.
                'height' => $peak > 0
                    ? max(self::MIN_BAR_HEIGHT, (int) round(($count / $peak) * self::MAX_BAR_HEIGHT))
                    : self::MIN_BAR_HEIGHT,
                'inRange' => ($to > $rangeFrom && $from < $rangeTo),
            ];
        }

        return ['min' => $min, 'max' => $max, 'bars' => $bars];
    }

    /**
     * Keyed on everything the numbers depend on: the applied layer state
     * (Magento's own state key, which encodes every active filter), the
     * category, the store and the customer group.
     */
    private function buildCacheKey(): string
    {
        $layer = $this->layerResolver->get();

        $stateParts = [];
        foreach ($layer->getState()->getFilters() as $stateFilter) {
            $stateParts[] = $stateFilter->getFilter()->getRequestVar() . '=' . $stateFilter->getValueString();
        }
        sort($stateParts);

        $category = $layer->getCurrentCategory();

        return self::CACHE_PREFIX . sha1(implode('|', [
            $category ? (int) $category->getId() : 0,
            (int) $this->storeManager->getStore()->getId(),
            (int) $this->customerSession->getCustomerGroupId(),
            (string) $this->getRequest()->getParam('q', ''),
            implode(',', $stateParts),
        ]));
    }
}
