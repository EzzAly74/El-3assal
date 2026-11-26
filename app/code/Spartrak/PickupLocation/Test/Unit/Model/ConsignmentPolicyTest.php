<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Test\Unit\Model;

use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\PickupLocation\Api\ConsignmentRepositoryInterface;
use Spartrak\PickupLocation\Api\Data\ConsignmentInterface;
use Spartrak\PickupLocation\Model\ConsignmentPolicy;
use Spartrak\PickupLocation\Model\DepotRepository;
use Spartrak\PickupLocation\Model\FulfilmentChannel;
use Spartrak\PickupLocation\Model\LocationCatalog;
use Spartrak\PickupLocation\Model\OperatorRepository;
use Spartrak\PickupLocation\Model\OrderDestination;
use Spartrak\PickupLocation\Model\PickupType;

/**
 * The two questions this class answers must NOT be the same one.
 *
 *   requiresConsignment()  must a driver be supplied before dispatch?
 *   carriesWithDriver()    is one actually carrying this order?
 *
 * The `موقف مخصص` defect was the second reading the first: a depot the
 * customer typed at checkout has no depot id, so the network rule says "no
 * driver required" — and the customer's order page concluded "no driver",
 * hiding a card whose contents an admin had already saved.
 *
 * @covers \Spartrak\PickupLocation\Model\ConsignmentPolicy
 */
class ConsignmentPolicyTest extends TestCase
{
    private const ORDER_ID = 77;

    /** A listed depot whose operator carries with a driver. */
    private const DRIVER_DEPOT = 4;

    /** A listed depot whose parcels wait at the station. */
    private const SELF_COLLECT_DEPOT = 9;

    private FulfilmentChannel&MockObject $channel;

    private OrderDestination&MockObject $destination;

    private LocationCatalog&MockObject $locations;

    private ConsignmentRepositoryInterface&MockObject $consignments;

    protected function setUp(): void
    {
        $this->channel = $this->createMock(FulfilmentChannel::class);
        $this->destination = $this->createMock(OrderDestination::class);
        $this->locations = $this->createMock(LocationCatalog::class);
        $this->consignments = $this->createMock(ConsignmentRepositoryInterface::class);

        $this->locations->method('getDepotById')->willReturnCallback(
            static fn (int $id): ?array => match ($id) {
                self::DRIVER_DEPOT => ['id' => $id, 'requires_consignment' => true],
                self::SELF_COLLECT_DEPOT => ['id' => $id, 'requires_consignment' => false],
                default => null,
            }
        );
    }

    public function testADeliveryOrderNeverCarriesADriver(): void
    {
        $this->channel->method('isDepot')->willReturn(false);
        $this->consignments->expects(self::never())->method('getByOrderId');

        $policy = $this->policy();

        self::assertFalse($policy->requiresConsignment($this->order()));
        self::assertFalse($policy->carriesWithDriver($this->order()));
        self::assertFalse($policy->isSelfCollectDepot($this->order()));
    }

    public function testAListedDepotOnADriverNetworkRequiresAndCarriesOne(): void
    {
        $this->depotOrder(self::DRIVER_DEPOT);
        $this->consignments->expects(self::never())->method('getByOrderId');

        $policy = $this->policy();

        self::assertTrue($policy->requiresConsignment($this->order()));
        self::assertTrue($policy->carriesWithDriver($this->order()));
        self::assertFalse($policy->isSelfCollectDepot($this->order()));
    }

    public function testAStationWithNoDriverAndNoRecordIsSelfCollect(): void
    {
        $this->depotOrder(self::SELF_COLLECT_DEPOT);
        $this->consignments->method('getByOrderId')->willReturn(null);

        $policy = $this->policy();

        self::assertFalse($policy->requiresConsignment($this->order()));
        self::assertFalse($policy->carriesWithDriver($this->order()));
        self::assertTrue($policy->isSelfCollectDepot($this->order()));
    }

    /**
     * THE REPORTED DEFECT. A customer-added depot carries no id, so no network
     * demands a driver — but one has been recorded, so the order is with him.
     */
    public function testACustomDepotWithARecordedDriverCarriesOne(): void
    {
        $this->depotOrder(null);
        $this->consignments->method('getByOrderId')->willReturn($this->consignment('Ezz aly', '01122334455'));

        $policy = $this->policy();

        self::assertFalse($policy->requiresConsignment($this->order()), 'nothing may be demanded of it');
        self::assertTrue($policy->carriesWithDriver($this->order()), 'but a driver is recorded');
        self::assertFalse($policy->isSelfCollectDepot($this->order()), 'so it is not a self-collect station');
    }

    /**
     * On a customer-added depot the panel marks From station and the vehicle
     * photo OPTIONAL, so a dispatcher who fills in the name, the number and
     * the plate has completed the form the screen gave them. Demanding all
     * five here hid the card on exactly that order.
     */
    public function testTheOptionalFieldsAreNotRequiredForACard(): void
    {
        $this->depotOrder(null);
        $this->consignments->method('getByOrderId')
            ->willReturn($this->consignment('Ezz aly', '01122334455', isComplete: false));

        self::assertTrue($this->policy()->carriesWithDriver($this->order()));
    }

    public function testACustomDepotWithNoDriverYetIsStillSelfCollect(): void
    {
        $this->depotOrder(null);
        $this->consignments->method('getByOrderId')->willReturn(null);

        self::assertTrue($this->policy()->isSelfCollectDepot($this->order()));
    }

    /**
     * A number with nobody's name attached asks the customer to ring a
     * stranger they cannot ask for, and a name with no number is not a card
     * at all — the phone is the only actionable item on it (§5).
     *
     * @dataProvider notADriver
     */
    public function testBelowANameAndANumberThereIsNoCard(string $name, string $phone): void
    {
        $this->depotOrder(null);
        $this->consignments->method('getByOrderId')->willReturn($this->consignment($name, $phone));

        $policy = $this->policy();

        self::assertFalse($policy->carriesWithDriver($this->order()));
        self::assertTrue($policy->isSelfCollectDepot($this->order()));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function notADriver(): array
    {
        return [
            'nothing at all' => ['', ''],
            'a name with no number' => ['Ezz aly', ''],
            'a number with no name' => ['', '01122334455'],
            'whitespace' => ['  ', '  '],
        ];
    }

    /**
     * The order page asks four times in one render; the row is read once.
     */
    public function testTheRecordIsReadOncePerOrder(): void
    {
        $this->depotOrder(null);
        $this->consignments->expects(self::once())
            ->method('getByOrderId')
            ->with(self::ORDER_ID)
            ->willReturn($this->consignment('Ezz aly', '01122334455'));

        $policy = $this->policy();
        $order = $this->order();

        $policy->carriesWithDriver($order);
        $policy->carriesWithDriver($order);
        $policy->isSelfCollectDepot($order);
    }

    /**
     * An order mid-placement has no id and therefore no row; asking for one
     * would be a query that can only answer nothing.
     */
    public function testAnUnsavedOrderIsNotQueried(): void
    {
        $this->depotOrder(null);
        $this->consignments->expects(self::never())->method('getByOrderId');

        self::assertFalse($this->policy()->carriesWithDriver($this->order(0)));
    }

    private function depotOrder(?int $destinationId): void
    {
        $this->channel->method('isDepot')->willReturn(true);
        $this->channel->method('get')->willReturn(PickupType::DEPOT);
        $this->destination->method('getLocationId')->willReturn($destinationId);
    }

    private function consignment(
        string $driverName,
        string $driverPhone,
        bool $isComplete = true
    ): ConsignmentInterface&MockObject {
        $consignment = $this->createMock(ConsignmentInterface::class);
        $consignment->method('getDriverName')->willReturn($driverName);
        $consignment->method('getDriverPhone')->willReturn($driverPhone);
        // Present so a test can state that the five-field gate is NOT what
        // this class reads; nothing here should call it.
        $consignment->method('isComplete')->willReturn($isComplete);

        return $consignment;
    }

    private function order(int $id = self::ORDER_ID): OrderInterface&MockObject
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn($id);

        return $order;
    }

    private function policy(): ConsignmentPolicy
    {
        return new ConsignmentPolicy(
            $this->channel,
            $this->destination,
            $this->locations,
            $this->createMock(DepotRepository::class),
            $this->createMock(OperatorRepository::class),
            $this->consignments
        );
    }
}
