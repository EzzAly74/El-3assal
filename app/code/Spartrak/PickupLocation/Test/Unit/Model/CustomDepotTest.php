<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Test\Unit\Model;

use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Directory\Model\ResourceModel\Region\Collection as RegionCollection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Spartrak\PickupLocation\Model\CustomDepot;

/**
 * @covers \Spartrak\PickupLocation\Model\CustomDepot
 */
class CustomDepotTest extends TestCase
{
    private CustomDepot $model;

    public static function setUpBeforeClass(): void
    {
        $factory = 'Magento\Directory\Model\ResourceModel\Region\CollectionFactory';

        if (!class_exists($factory)) {
            eval('namespace Magento\Directory\Model\ResourceModel\Region;'
                . ' class CollectionFactory { public function create(array $data = []) { return null; } }');
        }
    }

    protected function setUp(): void
    {
        $collection = $this->createMock(RegionCollection::class);
        $collection->method('addCountryFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            new DataObject(['id' => 1105, 'name' => 'القاهرة', 'default_name' => 'Cairo']),
            new DataObject(['id' => 1106, 'name' => '', 'default_name' => 'Giza']),
        ]));

        $factory = $this->getMockBuilder('Magento\Directory\Model\ResourceModel\Region\CollectionFactory')
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $factory->method('create')->willReturn($collection);

        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('EG');

        $this->model = new CustomDepot($factory, $config);
    }

    private function information(string $name, string $details, int $regionId): ShippingInformationInterface
    {
        $extension = new class ($name, $details, $regionId) {
            public function __construct(
                private string $name,
                private string $details,
                private int $regionId
            ) {
            }

            public function getSpartrakCustomDepotName(): string
            {
                return $this->name;
            }

            public function getSpartrakCustomDepotDetails(): string
            {
                return $this->details;
            }

            public function getSpartrakCustomDepotRegionId(): int
            {
                return $this->regionId;
            }
        };

        $information = $this->createMock(ShippingInformationInterface::class);
        $information->method('getExtensionAttributes')->willReturn($extension);

        return $information;
    }

    public function testAListedDepotIsNotCustom(): void
    {
        self::assertNull($this->model->fromShippingInformation($this->information('', '', 0)));
    }

    public function testACompleteCustomDepotBecomesALocation(): void
    {
        $location = $this->model->fromShippingInformation(
            $this->information('  موقف <b>السيدة</b>  زينب ', "بجوار\nالمسجد", 1105)
        );

        self::assertSame(
            ['id' => 0, 'name' => 'موقف السيدة زينب', 'address' => 'بجوار المسجد', 'region' => 'القاهرة', 'region_id' => 1105],
            $location
        );
    }

    public function testTheRegionNameFallsBackToTheDefault(): void
    {
        self::assertSame('Giza', $this->model->fromShippingInformation($this->information('a', 'b', 1106))['region']);
    }

    public function testAnUnknownGovernorateIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->model->fromShippingInformation($this->information('a', 'b', 9999));
    }

    public function testMissingDetailsAreRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->model->fromShippingInformation($this->information('a', '   ', 1105));
    }

    public function testOverlongInputIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->model->fromShippingInformation($this->information(str_repeat('م', 101), 'b', 1105));
    }

    public function testIsCustomReadsTheExplicitFlag(): void
    {
        self::assertTrue($this->model->isCustom(new DataObject([CustomDepot::FLAG => '1'])));
        self::assertFalse($this->model->isCustom(new DataObject(['spartrak_pickup_id' => null])));
        self::assertFalse($this->model->isCustom(null));
    }
}
