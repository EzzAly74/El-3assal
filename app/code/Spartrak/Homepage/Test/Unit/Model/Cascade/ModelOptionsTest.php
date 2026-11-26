<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Test\Unit\Model\Cascade;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Entity\Attribute\Source\Table;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\AttributeFilterUrl;
use Spartrak\Homepage\Model\Cascade\ModelOptions;
use Spartrak\Homepage\Model\ResourceModel\CascadeModelIndex;

/**
 * @covers \Spartrak\Homepage\Model\Cascade\ModelOptions
 */
class ModelOptionsTest extends TestCase
{
    private const STORE_ID = 1;

    private const MODEL_ATTRIBUTE_ID = '42';

    private const BRAND_ATTRIBUTE_ID = '83';

    /**
     * In admin option order, with string ids and the leading empty
     * placeholder — the shape Table::getAllOptions() really returns.
     */
    private const OPTIONS = [
        ['label' => ' ', 'value' => ''],
        ['value' => '7', 'label' => '912'],
        ['value' => '3', 'label' => '511'],
        ['value' => '9', 'label' => '413'],
    ];

    private ProductAttributeRepositoryInterface&MockObject $attributes;

    private CascadeModelIndex&MockObject $index;

    private CacheInterface&MockObject $cache;

    private LoggerInterface&MockObject $logger;

    private Table&MockObject $source;

    private BrandModelLinksInterface&MockObject $links;

    private ModelOptions $modelOptions;

    protected function setUp(): void
    {
        $this->source = $this->createMock(Table::class);
        $this->source->method('getAllOptions')->willReturn(self::OPTIONS);

        $model = $this->createMock(Attribute::class);
        $model->method('getAttributeId')->willReturn(self::MODEL_ATTRIBUTE_ID);
        $model->method('getSource')->willReturn($this->source);

        $brand = $this->createMock(Attribute::class);
        $brand->method('getAttributeId')->willReturn(self::BRAND_ATTRIBUTE_ID);

        $this->attributes = $this->createMock(ProductAttributeRepositoryInterface::class);
        $this->attributes->method('get')->willReturnMap([
            ['model', $model],
            ['brand', $brand],
        ]);

        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => '/' . $route . '?' . http_build_query($params['_query'])
        );

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(self::STORE_ID);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->index = $this->createMock(CascadeModelIndex::class);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->links = $this->createMock(BrandModelLinksInterface::class);

        $this->modelOptions = new ModelOptions(
            $this->attributes,
            $this->index,
            new AttributeFilterUrl($url),
            $storeManager,
            $this->cache,
            new Json(),
            $this->logger,
            $this->links
        );
    }

    public function testListsOnlyModelsWithProductsInAdminOptionOrder(): void
    {
        // The index answers in its own order; the dropdown must not.
        $this->index->method('getOptionIds')->willReturn([9, 7]);

        $options = $this->modelOptions->getOptions(0);

        self::assertSame(['912', '413'], array_column($options, 'label'));
        self::assertSame(['7', '9'], array_column($options, 'value'));
    }

    public function testOnlyResolvesTheBrandAttributeWhenABrandIsChosen(): void
    {
        $this->links->method('getModelIds')->willReturn([]);
        $this->index->expects(self::exactly(2))
            ->method('getOptionIds')
            ->willReturnCallback(function (int $store, int $model, int $brandAttr, int $brand, array $only): array {
                static $call = 0;
                $expected = [
                    [self::STORE_ID, 42, 0, 0, []],
                    [self::STORE_ID, 42, 83, 5, []],
                ][$call++];
                self::assertSame($expected, [$store, $model, $brandAttr, $brand, $only]);

                return [];
            });

        $this->modelOptions->getOptions(0);
        $this->modelOptions->getOptions(5);
    }

    public function testALinkedBrandOffersOnlyItsLinkedModelsThatHaveProducts(): void
    {
        $this->links->expects(self::once())->method('getModelIds')->with(5)->willReturn([7, 3]);
        $this->index->expects(self::once())
            ->method('getOptionIds')
            ->with(self::STORE_ID, 42, 83, 5, [7, 3])
            // 3 is linked but has no products: the index leaves it out.
            ->willReturn([7]);

        self::assertSame(['912'], array_column($this->modelOptions->getOptions(5), 'label'));
    }

    public function testNoBrandMeansNoLinkLookup(): void
    {
        $this->links->expects(self::never())->method('getModelIds');
        $this->index->method('getOptionIds')->willReturn([]);

        $this->modelOptions->getOptions(0);
    }

    public function testEachModelCarriesTheSameKindOfDestinationAsABrand(): void
    {
        $this->index->method('getOptionIds')->willReturn([7]);

        $options = $this->modelOptions->getOptions(0);

        self::assertSame('/catalogsearch/result?q=912&model=7', $options[0]['url']);
    }

    public function testLabelsAreCachedPerStoreUnderTheTagEveryAttributeSaveCleans(): void
    {
        $this->index->method('getOptionIds')->willReturn([7]);

        $this->cache->expects(self::once())
            ->method('save')
            ->with(
                self::isType('string'),
                'spartrak_cascade_model_options_' . self::STORE_ID,
                self::containsIdentical('EAV_ATTRIBUTE')
            );

        $this->modelOptions->getOptions(0);
    }

    public function testACachedListIsServedWithoutReadingTheOptionTable(): void
    {
        $this->cache->method('load')->willReturn((new Json())->serialize([
            ['value' => '3', 'label' => '511', 'url' => '/x'],
        ]));
        $this->source->expects(self::never())->method('getAllOptions');
        $this->index->method('getOptionIds')->willReturn([3]);

        self::assertSame(['511'], array_column($this->modelOptions->getOptions(0), 'label'));
    }

    public function testNoModelAttributeMeansNoFieldAndNoQuery(): void
    {
        $attributes = $this->createMock(ProductAttributeRepositoryInterface::class);
        $attributes->method('get')->willThrowException(new NoSuchEntityException());
        $this->index->expects(self::never())->method('getOptionIds');

        $modelOptions = new ModelOptions(
            $attributes,
            $this->index,
            new AttributeFilterUrl($this->createMock(UrlInterface::class)),
            $this->createMock(StoreManagerInterface::class),
            $this->cache,
            new Json(),
            $this->logger,
            $this->links
        );

        self::assertFalse($modelOptions->isAvailable());
        self::assertSame([], $modelOptions->getOptions(5));
    }

    public function testAFailedIndexReadIsLoggedAndLeavesTheFieldEmpty(): void
    {
        $this->index->method('getOptionIds')->willThrowException(new \RuntimeException('gone'));
        $this->logger->expects(self::once())->method('error');

        self::assertSame([], $this->modelOptions->getOptions(0));
    }
}
