<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\Exception\LocalizedException;

/**
 * A request's status and the moves between them.
 *
 *   in_review ──sales prices──▶ ready ──▶ accepted | declined
 *                                 │
 *                                 └─"اطلب سعر أفضل" (once)─▶ negotiating
 *                                                              │
 *            ready (coupon | price kept) ◀──sales answers──────┤
 *                                                              └─▶ accepted | declined
 *
 * Figma shows four pills — قيد المراجعة, جاهز, تم القبول, تم الرفض — and
 * `negotiating` wears the in-review pill with its own yellow band (D3).
 * `cancelled` has no frame: it is what an open request becomes when its
 * business account is cancelled, and only the admin sees it.
 */
class Status
{
    public const IN_REVIEW = 'in_review';
    public const READY = 'ready';
    public const NEGOTIATING = 'negotiating';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';
    public const CANCELLED = 'cancelled';

    /** @var array<string, string[]> from => allowed to */
    private const MOVES = [
        self::IN_REVIEW => [self::READY, self::CANCELLED],
        self::READY => [self::ACCEPTED, self::DECLINED, self::NEGOTIATING, self::CANCELLED],
        self::NEGOTIATING => [self::READY, self::ACCEPTED, self::DECLINED, self::CANCELLED],
        self::ACCEPTED => [],
        self::DECLINED => [],
        self::CANCELLED => [],
    ];

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return array_keys(self::MOVES);
    }

    /**
     * Still waiting for somebody: what a cancelled business account closes.
     *
     * @return string[]
     */
    public static function open(): array
    {
        return [self::IN_REVIEW, self::READY, self::NEGOTIATING];
    }

    public static function canMove(string $from, string $to): bool
    {
        return in_array($to, self::MOVES[$from] ?? [], true);
    }

    /**
     * @throws LocalizedException
     */
    public static function assertMove(string $from, string $to): void
    {
        if (!self::canMove($from, $to)) {
            throw new LocalizedException(__('This quotation can no longer be changed this way.'));
        }
    }
}
