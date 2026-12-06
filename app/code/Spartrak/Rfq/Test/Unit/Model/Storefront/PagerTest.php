<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model\Storefront;

use PHPUnit\Framework\TestCase;
use Spartrak\Rfq\Model\Storefront\Pager;

/**
 * Figma B1 «عرض 1–4 من 16 طلب» (4 per page) and B3 «عرض 1–6 من 24 منتج».
 *
 * @covers \Spartrak\Rfq\Model\Storefront\Pager
 */
class PagerTest extends TestCase
{
    public function testTheFigmaListCaption(): void
    {
        self::assertSame(['page' => 1, 'pages' => 4, 'from' => 1, 'to' => 4, 'total' => 16], Pager::state(1, 4, 16));
    }

    public function testTheFigmaLinesCaption(): void
    {
        self::assertSame(['page' => 1, 'pages' => 4, 'from' => 1, 'to' => 6, 'total' => 24], Pager::state(1, 6, 24));
    }

    public function testALastPartialPage(): void
    {
        self::assertSame(['page' => 3, 'pages' => 3, 'from' => 9, 'to' => 10, 'total' => 10], Pager::state(3, 4, 10));
    }

    public function testAPageOutOfRangeIsClamped(): void
    {
        self::assertSame(3, Pager::state(99, 4, 10)['page']);
        self::assertSame(1, Pager::state(-2, 4, 10)['page']);
    }

    public function testAnEmptyListIsOnePageOfNothing(): void
    {
        self::assertSame(['page' => 1, 'pages' => 1, 'from' => 0, 'to' => 0, 'total' => 0], Pager::state(1, 4, 0));
    }

    public function testUpToSevenPagesAreAllShown(): void
    {
        self::assertSame([1, 2, 3, 4], Pager::numbers(1, 4));
        self::assertSame([1, 2, 3, 4, 5, 6, 7], Pager::numbers(4, 7));
    }

    public function testManyPagesKeepTheEndsAndTheNeighboursWithGaps(): void
    {
        self::assertSame([1, 0, 4, 5, 6, 0, 20], Pager::numbers(5, 20));
        self::assertSame([1, 2, 0, 20], Pager::numbers(1, 20));
        self::assertSame([1, 0, 19, 20], Pager::numbers(20, 20));
        self::assertSame([1, 2, 3, 0, 20], Pager::numbers(2, 20));
    }
}
