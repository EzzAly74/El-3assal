<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Observer;

use Magento\Catalog\Model\Indexer\Product\Price\Processor;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;

/**
 * A saved or deleted tier changes what a whole customer group pays, so two
 * things have to go: the cached group map, and the price index.
 *
 * Also bound to customer group saves and deletes (etc/events.xml): the map is
 * keyed by group id, so a group created, renamed or removed outside a tier
 * save would otherwise go unrecognised until the cache was flushed by hand.
 *
 * WHY THE PRICE INDEX IS INVALIDATED AND NOT REINDEXED
 * ====================================================
 * Reindexing 8,908 products across every customer group inside an admin save
 * would hold the request open for minutes. Invalidating marks the index and
 * lets cron rebuild it on the next run — the same thing Magento does for a
 * catalog price rule, and the same place an admin already looks when a price
 * change has not appeared yet (System > Index Management).
 *
 * The CACHE, by contrast, is dropped immediately: it is two rows of data, and
 * leaving it stale would mean the runtime projection using the OLD discount
 * while the index rebuilds with the new one — the two disagreeing is far
 * worse than either being briefly behind.
 */
class InvalidatePricing implements ObserverInterface
{
    public function __construct(
        private readonly AudienceGroups $audienceGroups,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->audienceGroups->flush();

        // Invalidate regardless of the indexer's mode. On "Update by
        // Schedule" the mview is driven by table subscriptions and
        // spartrak_b2b_tier is not one of them — a tier change touches no
        // catalog table, so nothing would ever be queued. An invalidated view
        // is rebuilt in full by cron whichever mode it is in, which is what
        // this change actually needs.
        $this->indexerRegistry->get(Processor::INDEXER_ID)->invalidate();
    }
}
