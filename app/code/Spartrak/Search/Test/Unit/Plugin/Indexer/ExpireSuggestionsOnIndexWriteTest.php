<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Search\Test\Unit\Plugin\Indexer;

use Magento\Elasticsearch\Model\Indexer\IndexerHandler;
use Magento\Framework\Indexer\CacheContext;
use PHPUnit\Framework\TestCase;
use Spartrak\Search\Controller\Ajax\Suggest;
use Spartrak\Search\Plugin\Indexer\ExpireSuggestionsOnIndexWrite;

/**
 * @covers \Spartrak\Search\Plugin\Indexer\ExpireSuggestionsOnIndexWrite
 */
class ExpireSuggestionsOnIndexWriteTest extends TestCase
{
    public function testWritingTheIndexQueuesThePanelCacheForCleaning(): void
    {
        // Core's real context: what core's indexer plugins clean is exactly
        // what getIdentities() returns.
        $context = new CacheContext();
        $handler = $this->createMock(IndexerHandler::class);

        $result = (new ExpireSuggestionsOnIndexWrite($context))->afterSaveIndex($handler, $handler);

        self::assertSame($handler, $result);
        self::assertContains(Suggest::CACHE_TAG, $context->getIdentities());
    }

    public function testRemovingFromTheIndexQueuesThePanelCacheForCleaning(): void
    {
        $context = new CacheContext();
        $handler = $this->createMock(IndexerHandler::class);

        (new ExpireSuggestionsOnIndexWrite($context))->afterDeleteIndex($handler, $handler);

        self::assertContains(Suggest::CACHE_TAG, $context->getIdentities());
    }
}
