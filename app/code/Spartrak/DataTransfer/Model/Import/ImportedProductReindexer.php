<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Import;

use Magento\Catalog\Model\Product;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\Config\DependencyInfoProviderInterface;
use Magento\Framework\Indexer\DeferredCacheCleanerInterface;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Indexer\StateInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Indexer\Model\ResourceModel\Indexer\State as StateResource;
use Psr\Log\LoggerInterface;

/**
 * Brings the storefront up to date with a product import — for exactly the
 * products the import wrote, nothing else.
 *
 * WHY. Magento's product import writes straight to the database. For an
 * indexer set to "Update on Save" it then does next to nothing: price and
 * search are not touched at all, EAV / catalog rule / flat are only marked
 * INVALID, which waits for a full reindex by cron (or by hand). So a new price
 * or name stays invisible until someone runs indexer:reindex — and that full
 * reindex rebuilds every product to apply a change to a few.
 *
 * WHAT. The import's own bunch-save event hands over the ids it saved
 * (Observer\CollectImportedProducts). When the import is done, each indexer
 * below reindexes THOSE ids (reindexList — the partial reindex a product save
 * runs), their storefront cache tags are cleaned, and an indexer the import
 * invalidated is set back to valid if it was valid before the import began.
 *
 * IN BOTH INDEXER MODES. "Update by Schedule" (the 2.4.7+ default) would
 * otherwise leave an import invisible on category and search pages until
 * cron next drains the changelog — and not at all where cron is late or not
 * running. The changelog entries stay, so cron later re-applies the same
 * values; that repeat is cheap and keeps freshness from depending on cron.
 * The Excel import sends only the rows that changed (Model\Product\Importer),
 * so this is a handful of products, not the catalogue.
 *
 * Ids are reindexed in chunks so one import of the whole catalogue never
 * becomes one giant query. A failure is logged and its indexer marked
 * invalid (so the admin's "reindex required" notice and cron pick it up);
 * the import itself has already succeeded and is not undone.
 */
class ImportedProductReindexer
{
    private const CHUNK = 1000;

    /** @var array<int, true> product id => true */
    private array $productIds = [];

    /** @var array<string, bool> indexer id => was valid when the import began */
    private array $wasValid = [];

    /**
     * @param string[] $indexerIds product-id indexers, in the order they must run
     */
    public function __construct(
        private readonly IndexerRegistry $indexerRegistry,
        private readonly DependencyInfoProviderInterface $dependencyInfo,
        private readonly DeferredCacheCleanerInterface $cacheCleaner,
        private readonly CacheContext $cacheContext,
        private readonly StateResource $stateResource,
        private readonly LoggerInterface $logger,
        private readonly array $indexerIds = []
    ) {
    }

    /**
     * Called as an import starts: forget any earlier import, note which
     * indexers are valid now.
     */
    public function begin(): void
    {
        $this->productIds = [];
        $this->wasValid = [];

        foreach ($this->indexerIds as $indexerId) {
            $indexer = $this->indexer($indexerId);

            if ($indexer !== null) {
                $this->wasValid[$indexerId] = $indexer->isValid();
            }
        }
    }

    /**
     * @param int[] $productIds
     */
    public function add(array $productIds): void
    {
        foreach ($productIds as $productId) {
            $this->productIds[(int) $productId] = true;
        }
    }

    /**
     * Called once the import has finished and invalidated what it invalidates.
     */
    public function finish(): void
    {
        $productIds = array_keys($this->productIds);
        $this->productIds = [];

        if ($productIds === []) {
            return;
        }

        $this->cacheCleaner->start();

        try {
            $handled = [];

            foreach ($this->indexerIds as $indexerId) {
                $indexer = isset($handled[$indexerId]) ? null : $this->indexer($indexerId);

                if ($indexer === null) {
                    continue;
                }

                // reindexList() also reindexes the dependent indexers that are
                // NOT on schedule (Indexer\DependencyDecorator) — don't run
                // those twice; a scheduled one still gets its own turn.
                foreach ($this->dependencyInfo->getIndexerIdsToRunAfter($indexerId) as $dependentId) {
                    $dependent = $this->indexer($dependentId);

                    if ($dependent !== null && !$dependent->isScheduled()) {
                        $handled[$dependentId] = true;
                    }
                }

                $this->reindex($indexer, $productIds);
            }

            $this->cacheContext->registerEntities(Product::CACHE_TAG, $productIds);
        } finally {
            $this->cacheCleaner->flush();
        }
    }

    /**
     * Only the storefront cache of these products, no indexer: for changes
     * no index holds, such as product photos.
     *
     * @param int[] $productIds
     */
    public function refreshPages(array $productIds): void
    {
        if ($productIds === []) {
            return;
        }

        $this->cacheCleaner->start();

        try {
            $this->cacheContext->registerEntities(Product::CACHE_TAG, array_values($productIds));
        } finally {
            $this->cacheCleaner->flush();
        }
    }

    /**
     * @param int[] $productIds
     */
    private function reindex(IndexerInterface $indexer, array $productIds): void
    {
        try {
            foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
                $indexer->reindexList($chunk);
            }
        } catch (\Throwable $e) {
            $this->logger->critical(
                sprintf('Reindexing %d imported products failed for indexer "%s".', count($productIds), $indexer->getId()),
                ['exception' => $e]
            );
            $indexer->invalidate();

            return;
        }

        // The import marked it invalid only because it changed these products,
        // which are now indexed. If it was already invalid, it stays so.
        // Saved as core's indexer:set-status saves it.
        $state = $indexer->getState();

        if (($this->wasValid[$indexer->getId()] ?? false) && !$indexer->isValid() && $state instanceof AbstractModel) {
            $this->stateResource->save($state->setStatus(StateInterface::STATUS_VALID));
        }
    }

    private function indexer(string $indexerId): ?IndexerInterface
    {
        try {
            return $this->indexerRegistry->get($indexerId);
        } catch (\InvalidArgumentException) {
            // Not on this install (e.g. the flat indexer while flat catalog is off).
            return null;
        }
    }
}
