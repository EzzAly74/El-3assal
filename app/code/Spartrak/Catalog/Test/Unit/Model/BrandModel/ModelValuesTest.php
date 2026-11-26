<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\BrandModel;

use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Model\BrandModel\ModelValues;

/**
 * @covers \Spartrak\Catalog\Model\BrandModel\ModelValues
 */
class ModelValuesTest extends TestCase
{
    public function testTheStoredStringIsReadAsAList(): void
    {
        self::assertSame([12, 13], ModelValues::toIds('12,13'));
    }

    public function testThePostedArrayIsReadAsTheSameList(): void
    {
        self::assertSame([12, 13], ModelValues::toIds(['12', '13']));
    }

    public function testASingleValueIsAListOfOne(): void
    {
        self::assertSame([12], ModelValues::toIds('12'));
        self::assertSame([12], ModelValues::toIds(12));
    }

    /**
     * @dataProvider emptyValues
     */
    public function testNothingIsAnEmptyList(mixed $value): void
    {
        self::assertSame([], ModelValues::toIds($value));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function emptyValues(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'false' => [false],
            'empty array' => [[]],
            'separators only' => [',,'],
            'a zero' => ['0'],
        ];
    }

    public function testTheListIsSortedAndDeduplicated(): void
    {
        self::assertSame([12, 13], ModelValues::toIds(['13', '12', '13']));
    }

    /**
     * `(int) ['12','13']` is 1 — a real option id belonging to a real and
     * entirely unrelated model. Nested values are skipped, never cast.
     */
    public function testANestedValueIsSkippedRatherThanCastToOne(): void
    {
        self::assertSame([12], ModelValues::toIds(['12', ['13']]));
    }

    public function testReorderingTheSameModelsIsNotAChange(): void
    {
        self::assertFalse(ModelValues::hasChanged('12,13', ['13', '12']));
    }

    public function testAddingAModelIsAChange(): void
    {
        self::assertTrue(ModelValues::hasChanged('12', ['12', '13']));
    }

    public function testRemovingEveryModelIsAChange(): void
    {
        self::assertTrue(ModelValues::hasChanged('12,13', null));
    }

    public function testSheetLabelsAreSplitAndTrimmed(): void
    {
        self::assertSame(['80', '1104'], ModelValues::splitLabels('80, 1104'));
    }

    public function testBlankSheetEntriesAreDropped(): void
    {
        self::assertSame(['80'], ModelValues::splitLabels('80, , '));
        self::assertSame([], ModelValues::splitLabels(''));
    }

    /**
     * An Arabic model name is a label like any other and must survive the
     * split with its spacing intact inside the label.
     */
    public function testArabicLabelsSurviveTheSplit(): void
    {
        self::assertSame(['٤ سلندر', '6C'], ModelValues::splitLabels('٤ سلندر,6C'));
    }
}
