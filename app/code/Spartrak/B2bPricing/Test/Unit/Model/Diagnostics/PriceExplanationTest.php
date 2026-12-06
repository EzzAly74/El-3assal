<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Diagnostics;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Indexer\Product\Price\PriceTableResolver;
use Magento\Catalog\Model\Product;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Api\AttributeValue;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Indexer\Dimension;
use Magento\Framework\Indexer\DimensionFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Group\GroupResolver;
use Spartrak\B2b\Model\Group\ManagedGroups;
use Spartrak\B2bPricing\Model\Diagnostics\PriceExplanation;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Price\Projector;

/**
 * The case the client reported (2026-12-06): an approved distributor, a 500
 * list price and a 350 distributor price.
 *
 * @covers \Spartrak\B2bPricing\Model\Diagnostics\PriceExplanation
 */
class PriceExplanationTest extends TestCase
{
    private const CUSTOMER = 7;
    private const DISTRIBUTOR_GROUP = 5;
    private const RETAIL_GROUP = 1;
    private const PRODUCT = 53615;

    private AudienceGroups&MockObject $audienceGroups;

    /** @var array<string, string>|false */
    private array|false $indexRow = ['price' => '500.0000', 'final_price' => '350.0000'];

    protected function setUp(): void
    {
        $this->audienceGroups = $this->createMock(AudienceGroups::class);
    }

    public function testEverythingRightHasNoProblem(): void
    {
        $this->audienceGroups->method('forGroup')->willReturnMap([
            [self::DISTRIBUTOR_GROUP, ['audience' => 'distributor', 'discount' => 0.0, 'tier_id' => null]],
        ]);

        $lines = $this->explain(self::DISTRIBUTOR_GROUP);

        self::assertSame([], $this->problems($lines));
        self::assertStringContainsString('350 (list price 500 shown struck)', $this->value($lines, 'This group pays'));
    }

    public function testAnAccountLeftInTheRetailGroupIsNamed(): void
    {
        $this->audienceGroups->method('forGroup')->willReturn(null);
        $this->indexRow = ['price' => '500.0000', 'final_price' => '500.0000'];

        $problems = $this->problems($this->explain(self::RETAIL_GROUP));

        self::assertSame(['Expected group'], $problems);
    }

    public function testAB2bGroupMissingFromTheCachedMapIsNamed(): void
    {
        $this->audienceGroups->method('forGroup')->willReturn(null);
        $this->indexRow = false;

        $problems = $this->problems($this->explain(self::DISTRIBUTOR_GROUP));

        self::assertSame(['B2B pricing map', 'Price index'], $problems);
    }

    public function testFlushingDropsTheCachedMapFirst(): void
    {
        $this->audienceGroups->expects(self::once())->method('flush');
        $this->audienceGroups->method('forGroup')->willReturn(null);

        $this->explain(self::DISTRIBUTOR_GROUP, true);
    }

    /**
     * @return array<int, array{label: string, value: string, status: string, hint: string}>
     */
    private function explain(int $customerGroup, bool $flush = false): array
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getGroupId')->willReturn($customerGroup);
        $customer->method('getStoreId')->willReturn(2);
        $customer->method('getEmail')->willReturn('owner@example.com');
        $customer->method('getCustomAttribute')->willReturnCallback(
            static fn (string $code): ?AttributeValue => match ($code) {
                Attributes::ACCOUNT_TYPE => (new AttributeValue())->setValue('distributor'),
                Attributes::STATUS => (new AttributeValue())->setValue('approved'),
                default => null,
            }
        );
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customers->method('getById')->with(self::CUSTOMER)->willReturn($customer);

        // The real class without its constructor, as in ProjectorTest.
        /** @var Product $product */
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
        $product->setData([
            'entity_id' => self::PRODUCT,
            'sku' => '1002',
            'type_id' => 'simple',
            'price' => '500.0000',
            'b2b_company_price' => '350.0000',
            'b2b_distributor_price' => '350.0000',
        ]);
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->method('get')->willReturn($product);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        $groups = $this->createMock(ManagedGroups::class);
        $groups->method('findByCode')->willReturn(self::DISTRIBUTOR_GROUP);
        $groups->method('codeOf')->willReturnMap([
            [self::DISTRIBUTOR_GROUP, 'B2B Distributor'],
            [self::RETAIL_GROUP, 'General'],
        ]);

        $resolver = $this->createMock(GroupResolver::class);
        $resolver->method('resolve')->willReturn(self::DISTRIBUTOR_GROUP);

        $projector = $this->createMock(Projector::class);
        $projector->method('figuresFor')->willReturnCallback(
            fn (iterable $items, int $group): array => [
                self::PRODUCT => [
                    'original' => 500.0,
                    'final' => $this->audienceGroups->forGroup($group) === null ? 500.0 : 350.0,
                ],
            ]
        );

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturnCallback(fn () => $this->indexRow);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        $tables = $this->createMock(PriceTableResolver::class);
        $tables->method('resolve')->willReturn('catalog_product_index_price');
        $dimensions = $this->createMock(DimensionFactory::class);
        $dimensions->method('create')->willReturn($this->createMock(Dimension::class));

        return (new PriceExplanation(
            $customers,
            $products,
            $stores,
            $groups,
            $resolver,
            $this->audienceGroups,
            $projector,
            $resource,
            $tables,
            $dimensions
        ))->explain(self::CUSTOMER, '1002', $flush);
    }

    /**
     * @param array<int, array{label: string, value: string, status: string, hint: string}> $lines
     * @return string[]
     */
    private function problems(array $lines): array
    {
        return array_values(array_map(
            static fn (array $line): string => $line['label'],
            array_filter($lines, static fn (array $line): bool => $line['status'] === PriceExplanation::PROBLEM)
        ));
    }

    /**
     * @param array<int, array{label: string, value: string, status: string, hint: string}> $lines
     */
    private function value(array $lines, string $label): string
    {
        foreach ($lines as $line) {
            if ($line['label'] === $label) {
                return $line['value'];
            }
        }

        self::fail('No line labelled ' . $label);
    }
}
