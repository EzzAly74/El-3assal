<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Import;

use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\Config\DependencyInfoProviderInterface;
use Magento\Framework\Indexer\DeferredCacheCleanerInterface;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Indexer\Model\Indexer\State;
use Magento\Indexer\Model\ResourceModel\Indexer\State as StateResource;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\Import\ImportedProductReindexer;

/**
 * @covers \Spartrak\DataTransfer\Model\Import\ImportedProductReindexer
 */
class ImportedProductReindexerTest extends TestCase
{
    /** @var array<string, array<int, int[]>> indexer id => reindexList calls */
    private array $calls = [];

    /** @var array<string, string> indexer id => status */
    private array $status = [];

    /** @var array<string, bool> */
    private array $scheduled = [];

    private CacheContext $cacheContext;

    private ImportedProductReindexer $reindexer;

    protected function setUp(): void
    {
        $this->status = ['rule' => 'valid', 'eav' => 'valid', 'price' => 'valid', 'search' => 'valid'];
        $this->scheduled = ['rule' => false, 'eav' => false, 'price' => false, 'search' => false];

        $registry = $this->createMock(IndexerRegistry::class);
        $registry->method('get')->willReturnCallback(function (string $id): IndexerInterface {
            if (!isset($this->status[$id])) {
                throw new \InvalidArgumentException($id);
            }

            return $this->indexer($id);
        });

        $dependencies = $this->createMock(DependencyInfoProviderInterface::class);
        $dependencies->method('getIndexerIdsToRunAfter')
            ->willReturnCallback(static fn (string $id): array => $id === 'price' ? ['search'] : []);

        $this->cacheContext = new CacheContext();
        $this->reindexer = new ImportedProductReindexer(
            $registry,
            $dependencies,
            $this->createMock(DeferredCacheCleanerInterface::class),
            $this->cacheContext,
            $this->createMock(StateResource::class),
            $this->createMock(LoggerInterface::class),
            ['rule', 'eav', 'price', 'search', 'flat']
        );
    }

    public function testReindexesOnlyImportedProductsAndSkipsDependentsAndMissingIndexers(): void
    {
        $this->reindexer->begin();
        $this->reindexer->add([5, 7]);
        $this->reindexer->add([7, 9]);
        $this->reindexer->finish();

        self::assertSame(['rule' => [[5, 7, 9]], 'eav' => [[5, 7, 9]], 'price' => [[5, 7, 9]]], $this->calls);
        self::assertSame(['cat_p_5', 'cat_p_7', 'cat_p_9'], $this->cacheContext->getIdentities());
    }

    public function testScheduledIndexersAreReindexedTooWithoutWaitingForCron(): void
    {
        $this->scheduled = ['rule' => true, 'eav' => true, 'price' => true, 'search' => false];

        $this->reindexer->begin();
        $this->reindexer->add([3]);
        $this->reindexer->finish();

        self::assertSame(['rule' => [[3]], 'eav' => [[3]], 'price' => [[3]]], $this->calls);
    }

    public function testScheduledDependentIsNotLeftToTheCascade(): void
    {
        // DependencyDecorator only cascades into dependents that are NOT on
        // schedule, so a scheduled search index needs its own reindexList().
        $this->scheduled['search'] = true;

        $this->reindexer->begin();
        $this->reindexer->add([3]);
        $this->reindexer->finish();

        self::assertSame([[3]], $this->calls['price']);
        self::assertSame([[3]], $this->calls['search']);
    }

    public function testRestoresValidityOnlyForIndexersTheImportInvalidated(): void
    {
        $this->status['rule'] = 'invalid';

        $this->reindexer->begin();
        $this->reindexer->add([1]);
        // What core's afterImportSource plugins do.
        $this->status['eav'] = 'invalid';
        $this->reindexer->finish();

        self::assertSame('valid', $this->status['eav']);
        self::assertSame('invalid', $this->status['rule']);
    }

    public function testChunksLargeImports(): void
    {
        $this->reindexer->begin();
        $this->reindexer->add(range(1, 2500));
        $this->reindexer->finish();

        self::assertSame([1000, 1000, 500], array_map('count', $this->calls['eav']));
    }

    public function testNothingImportedReindexesNothing(): void
    {
        $this->reindexer->begin();
        $this->reindexer->finish();

        self::assertSame([], $this->calls);
    }

    private function indexer(string $id): IndexerInterface
    {
        $state = $this->createMock(State::class);
        $state->method('setStatus')->willReturnCallback(function (string $status) use ($id, $state): State {
            $this->status[$id] = $status;

            return $state;
        });

        $indexer = $this->createMock(IndexerInterface::class);
        $indexer->method('getId')->willReturn($id);
        $indexer->method('getState')->willReturn($state);
        $indexer->method('isScheduled')->willReturnCallback(fn (): bool => $this->scheduled[$id]);
        $indexer->method('isValid')->willReturnCallback(fn (): bool => $this->status[$id] === 'valid');
        $indexer->method('reindexList')->willReturnCallback(function (array $ids) use ($id): void {
            $this->calls[$id][] = $ids;
        });

        return $indexer;
    }
}
