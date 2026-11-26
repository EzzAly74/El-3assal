<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Photo;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Photo\PhotoStore;
use Spartrak\DataTransfer\Model\Photo\ProductPhotoWriter;
use Spartrak\DataTransfer\Model\Product\GalleryLinks;

/**
 * @covers \Spartrak\DataTransfer\Model\Photo\ProductPhotoWriter
 */
class ProductPhotoWriterTest extends TestCase
{
    private const VARCHAR = 'catalog_product_entity_varchar';

    private Mysql&MockObject $connection;

    private GalleryLinks&MockObject $gallery;

    private PhotoStore&MockObject $store;

    /** @var array<string, array<int, array<string, mixed>>> table => rows written */
    private array $written = [];

    private int $nextValueId = 100;

    protected function setUp(): void
    {
        $select = $this->createMock(Select::class);
        $select->method($this->anything())->willReturnSelf();

        $this->connection = $this->createMock(Mysql::class);
        $this->connection->method('select')->willReturn($select);
        // 1st: product id => link id; 2nd: link id => highest gallery position.
        $this->connection->method('fetchPairs')->willReturnOnConsecutiveCalls([5 => 5, 6 => 6, 7 => 7], [5 => 2]);
        $this->connection->method('insert')->willReturnCallback(function (string $table, array $row): int {
            $this->written[$table][] = $row;

            return 1;
        });
        $this->connection->method('lastInsertId')->willReturnCallback(fn (): int => $this->nextValueId++);
        $this->connection->method('insertMultiple')->willReturnCallback(function (string $table, array $rows): int {
            $this->written[$table] = [...($this->written[$table] ?? []), ...$rows];

            return count($rows);
        });
        $this->connection->method('insertOnDuplicate')->willReturnCallback(function (string $table, array $rows): int {
            $this->written[$table] = [...($this->written[$table] ?? []), ...$rows];

            return count($rows);
        });

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $metadataPool = $this->createMock(MetadataPool::class);
        $metadataPool->method('getMetadata')->willReturn($metadata);

        $ids = ['media_gallery' => 90, 'image' => 1, 'small_image' => 2, 'thumbnail' => 3, 'swatch_image' => 4,
            'image_label' => 11, 'small_image_label' => 12, 'thumbnail_label' => 13];
        $eav = $this->createMock(EavConfig::class);
        $eav->method('getAttribute')->willReturnCallback(function (string $entity, string $code) use ($ids): Attribute {
            $attribute = $this->createMock(Attribute::class);
            $attribute->method('getId')->willReturn($ids[$code]);
            $attribute->method('getBackendTable')->willReturn(self::VARCHAR);

            return $attribute;
        });

        $this->gallery = $this->createMock(GalleryLinks::class);
        $this->store = $this->createMock(PhotoStore::class);
        $this->store->method('store')->willReturn('/p/i/piston.webp');

        $this->writer = new ProductPhotoWriter($resource, $metadataPool, $eav, $this->gallery, $this->store);
    }

    private ProductPhotoWriter $writer;

    public function testOnePhotoOnManyProductsIsStoredOnceAndEachProductGetsItsOwnGalleryRow(): void
    {
        $this->gallery->method('forProducts')->willReturn([]);
        $this->connection->expects(self::once())->method('commit');

        $cells = ['base_image' => 'piston.webp', 'small_image' => 'piston.webp', 'thumbnail_image' => 'piston.webp', 'swatch_image' => 'piston.webp'];
        $changed = $this->writer->write([5 => $cells, 6 => $cells, 7 => $cells], ['piston.webp' => '/batch/piston.webp']);

        self::assertSame([5, 6, 7], $changed);
        // One gallery row per product — never shared, so removing it from one keeps the others.
        self::assertCount(3, $this->written['catalog_product_entity_media_gallery']);
        self::assertSame([100, 101, 102], array_column($this->written['catalog_product_entity_media_gallery_value_to_entity'], 'value_id'));
        // Product 5 already had gallery images up to position 2: the new one goes after them.
        self::assertSame([3, 1, 1], array_column($this->written['catalog_product_entity_media_gallery_value'], 'position'));
        // All four roles, three products.
        self::assertCount(12, $this->written[self::VARCHAR]);
        self::assertSame(['/p/i/piston.webp'], array_values(array_unique(array_column($this->written[self::VARCHAR], 'value'))));
    }

    public function testAPhotoTheProductAlreadyHasIsNotAddedTwice(): void
    {
        $this->gallery->method('forProducts')->willReturn([5 => ['/p/i/piston.webp']]);

        $this->writer->write([5 => ['base_image' => '/p/i/piston.webp']], []);

        self::assertArrayNotHasKey('catalog_product_entity_media_gallery', $this->written);
        self::assertSame([['attribute_id' => 1, 'store_id' => 0, 'entity_id' => 5, 'value' => '/p/i/piston.webp']], $this->written[self::VARCHAR]);
    }

    public function testAltTextIsSetOnEveryRoleTheStorefrontShowsAndTheClearMarkerRemovesIt(): void
    {
        $this->gallery->method('forProducts')->willReturn([]);

        $this->writer->write([5 => ['base_image_label' => 'بستم دويتس'], 6 => ['base_image_label' => '__EMPTY__VALUE__']], []);

        $labels = array_map(static fn (array $r): array => [$r['entity_id'], $r['attribute_id'], $r['value']], $this->written[self::VARCHAR]);
        self::assertSame([
            [5, 11, 'بستم دويتس'], [5, 12, 'بستم دويتس'], [5, 13, 'بستم دويتس'],
            [6, 11, null], [6, 12, null], [6, 13, null],
        ], $labels);
    }

    public function testRowsWithoutPhotoCellsWriteNothingAtAll(): void
    {
        $this->connection->expects(self::never())->method('beginTransaction');

        self::assertSame([], $this->writer->write([5 => ['base_image' => ''], 6 => []], []));
    }

    public function testAProductDeletedSinceThePreviewIsSkippedNotACrash(): void
    {
        $this->gallery->method('forProducts')->willReturn([]);

        // Products 5, 6, 7 exist (setUp); 99 was deleted in the meantime.
        $changed = $this->writer->write([5 => ['base_image' => '/p/i/piston.webp'], 99 => ['base_image' => '/p/i/piston.webp']], []);

        self::assertSame([5], $changed);
        self::assertSame([5], array_column($this->written['catalog_product_entity_varchar'], 'entity_id'));
    }

    public function testAFailureRollsBackEverything(): void
    {
        $this->gallery->method('forProducts')->willReturn([]);
        $this->store->method('store')->willThrowException(new \RuntimeException('disk full'));

        $this->connection->expects(self::once())->method('rollBack');
        $this->connection->expects(self::never())->method('commit');
        $this->expectException(\RuntimeException::class);

        $this->writer->write([5 => ['base_image' => 'piston.webp']], ['piston.webp' => '/batch/piston.webp']);
    }
}
