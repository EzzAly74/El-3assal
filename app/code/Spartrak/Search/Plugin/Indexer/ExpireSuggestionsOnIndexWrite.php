<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Search\Plugin\Indexer;

use Magento\Elasticsearch\Model\Indexer\IndexerHandler;
use Magento\Framework\Indexer\CacheContext;
use Spartrak\Search\Controller\Ajax\Suggest;

/**
 * The cached suggestions panel expires whenever the search index changes.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * Two products carried Item Code SFT-13990. The results page listed both; the
 * header's suggestions panel listed one. The panel caches its rendered answer
 * per query (Controller\Ajax\Suggest), and that answer was taken before the
 * second product reached the search index.
 *
 * Nothing cleared it. The entry was tagged with the generic `cat_p`, and an
 * ADMIN product save never cleans that tag — Product::getIdentities() adds it
 * in the frontend area only. Nor does the reindex that actually puts the
 * product in the index: it cleans the saved product's own tag, and a product
 * missing from a cached answer is not in it. With indexers on Update by
 * Schedule the index changes a minute after the save anyway, so even clearing
 * on save would be early: a search in that minute re-caches the old answer.
 *
 * ===========================================================================
 * THE FIX
 * ===========================================================================
 * Expire on the event the panel actually depends on: documents written to or
 * removed from the search index. Registered through core's CacheContext, the
 * same channel IndexerHandler uses for category tags, so core's indexer
 * plugins clean it once per batch — after a cron mview run, a reindex on
 * save, or a full reindex alike — never once per product.
 *
 * Read path unchanged: a query still costs one cache lookup until the
 * catalogue really changes.
 */
class ExpireSuggestionsOnIndexWrite
{
    public function __construct(
        private readonly CacheContext $cacheContext
    ) {
    }

    /**
     * @param IndexerHandler $subject
     * @param IndexerHandler $result
     * @return IndexerHandler
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterSaveIndex(IndexerHandler $subject, $result)
    {
        $this->cacheContext->registerTags([Suggest::CACHE_TAG]);

        return $result;
    }

    /**
     * @param IndexerHandler $subject
     * @param IndexerHandler $result
     * @return IndexerHandler
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterDeleteIndex(IndexerHandler $subject, $result)
    {
        $this->cacheContext->registerTags([Suggest::CACHE_TAG]);

        return $result;
    }
}
