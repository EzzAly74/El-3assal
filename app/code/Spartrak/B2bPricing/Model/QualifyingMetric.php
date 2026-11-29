<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model;

use Magento\Framework\Phrase;

/**
 * What an automatic tier measures a customer by.
 *
 * ORDER_TOTAL is the client's own example — 50k–100k silver, 100k–200k gold,
 * 200k–500k platinum — and is summed in the store's BASE currency, so a
 * customer ordering in a second presentment currency is measured on the same
 * scale as everybody else.
 */
final class QualifyingMetric
{
    public const ORDER_TOTAL = 'order_total';

    public const ORDER_COUNT = 'order_count';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::ORDER_TOTAL, self::ORDER_COUNT];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function label(string $value): Phrase
    {
        return match ($value) {
            self::ORDER_TOTAL => __('Total order value'),
            self::ORDER_COUNT => __('Number of orders'),
            default => __('Unknown'),
        };
    }
}
