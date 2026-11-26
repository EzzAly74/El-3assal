<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Test\Unit\Model;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\PickupLocation\Api\Data\ConsignmentInterface;
use Spartrak\PickupLocation\Model\ConsignmentRequirements;

/**
 * @covers \Spartrak\PickupLocation\Model\ConsignmentRequirements
 */
class ConsignmentRequirementsTest extends TestCase
{
    private ConsignmentRequirements $requirements;

    protected function setUp(): void
    {
        $this->requirements = new ConsignmentRequirements();
    }

    public function testNothingRecordedIsNotStarted(): void
    {
        self::assertFalse($this->requirements->isStarted(null));
        self::assertFalse($this->requirements->isStarted($this->consignment()));
    }

    public function testNothingRecordedIsNotPartiallyFilledEither(): void
    {
        // An untouched group is a complete answer: nobody is carrying this
        // order. It must not be reported as half-done.
        self::assertFalse($this->requirements->isPartiallyFilled($this->consignment()));
    }

    /**
     * The reported defect: a name, a phone and a plate with no origin
     * station, saved, and the panel announcing "Ready to dispatch".
     */
    public function testAHalfRecordedDriverIsRefused(): void
    {
        $consignment = $this->consignment([
            'getDriverName' => 'Ezz aly',
            'getDriverPhone' => '01122334455',
            'getPlateNumber' => 'م ص ر ١٢٣٤',
        ]);

        self::assertTrue($this->requirements->isStarted($consignment));
        self::assertTrue($this->requirements->isPartiallyFilled($consignment));
        self::assertSame(
            ['From station', 'Vehicle photo'],
            array_map('strval', $this->requirements->getMissing($consignment))
        );
    }

    public function testAWholeDriverIsNotPartiallyFilled(): void
    {
        self::assertFalse($this->requirements->isPartiallyFilled($this->consignment($this->everyField())));
    }

    /**
     * The file input cannot clear itself — "leave empty to keep the current
     * photo" — so a stored photograph must not hold the group open. Otherwise
     * a dispatcher who recorded a driver by mistake could never clear one.
     */
    public function testAStoredPhotoAloneDoesNotStartTheGroup(): void
    {
        $consignment = $this->consignment(['getVehiclePhoto' => '0/1/van.jpg']);

        self::assertFalse($this->requirements->isStarted($consignment));
        self::assertFalse($this->requirements->isPartiallyFilled($consignment));
    }

    public function testThePhotoIsStillRequiredOnceADriverIsBeingRecorded(): void
    {
        $consignment = $this->consignment(array_diff_key($this->everyField(), ['getVehiclePhoto' => null]));

        self::assertTrue($this->requirements->isPartiallyFilled($consignment));
        self::assertStringContainsString('Vehicle photo', $this->requirements->getMissingAsText($consignment));
    }

    public function testWhitespaceIsNotAValue(): void
    {
        self::assertFalse($this->requirements->isStarted($this->consignment(['getDriverName' => '   '])));
    }

    /**
     * The form's asterisks, the checklist and the dispatch gate all read this
     * one list, so a sixth field cannot reach three of them and miss the
     * fourth.
     */
    public function testTheFieldListIsTheFormsOwnInputNames(): void
    {
        self::assertSame(
            ['driver_name', 'driver_phone', 'plate_number', 'origin_station', 'vehicle_photo'],
            array_keys($this->requirements->getFields())
        );
    }

    /**
     * @return array<string, string>
     */
    private function everyField(): array
    {
        return [
            'getDriverName' => 'Ezz aly',
            'getDriverPhone' => '01122334455',
            'getPlateNumber' => 'م ص ر ١٢٣٤',
            'getOriginStation' => 'موقف العاشر',
            'getVehiclePhoto' => '0/1/van.jpg',
        ];
    }

    /**
     * @param array<string, string> $values getter => value
     */
    private function consignment(array $values = []): ConsignmentInterface&MockObject
    {
        $consignment = $this->createMock(ConsignmentInterface::class);

        foreach ([
            'getDriverName',
            'getDriverPhone',
            'getPlateNumber',
            'getOriginStation',
            'getVehiclePhoto',
        ] as $getter) {
            $consignment->method($getter)->willReturn($values[$getter] ?? '');
        }

        return $consignment;
    }
}
