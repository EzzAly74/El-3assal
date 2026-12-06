<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Spartrak\Rfq\Model\Status;

/**
 * The quotation's life (03-rfq-quotations.md §2): priced once, one better-
 * price round, and accepted / declined / cancelled are final.
 *
 * @covers \Spartrak\Rfq\Model\Status
 */
class StatusTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function moves(): array
    {
        return [
            'priced' => [Status::IN_REVIEW, Status::READY, true],
            'accepted before pricing' => [Status::IN_REVIEW, Status::ACCEPTED, false],
            'better price asked' => [Status::READY, Status::NEGOTIATING, true],
            'answered' => [Status::NEGOTIATING, Status::READY, true],
            'accepted while negotiating' => [Status::NEGOTIATING, Status::ACCEPTED, true],
            'declined' => [Status::READY, Status::DECLINED, true],
            'reopened after accepting' => [Status::ACCEPTED, Status::READY, false],
            'accepted after declining' => [Status::DECLINED, Status::ACCEPTED, false],
            'account closed' => [Status::READY, Status::CANCELLED, true],
            'unknown state' => ['nonsense', Status::READY, false],
        ];
    }

    /**
     * @dataProvider moves
     */
    public function testCanMove(string $from, string $to, bool $allowed): void
    {
        self::assertSame($allowed, Status::canMove($from, $to));
    }

    public function testAssertMoveRefusesAFinalState(): void
    {
        $this->expectException(LocalizedException::class);
        Status::assertMove(Status::ACCEPTED, Status::DECLINED);
    }

    public function testOpenStatesAreTheOnesAClosedAccountCancels(): void
    {
        self::assertSame([Status::IN_REVIEW, Status::READY, Status::NEGOTIATING], Status::open());
    }
}
