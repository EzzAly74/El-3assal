<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model;

use Magento\Framework\Phrase;

/**
 * How customers get into a tier.
 *
 * MANUAL    an admin puts them there, and nothing moves them out again.
 * AUTOMATIC the nightly recalculation decides from the qualifying metric and
 *           the tier's [qualify_from, qualify_to) range.
 *
 * The mode is per TIER, not global, so a shop can run "gold and platinum by
 * spend, plus a hand-picked strategic-accounts tier" — which is how these
 * programmes actually tend to end up.
 *
 * A MANUAL ASSIGNMENT ALWAYS WINS. A customer pinned by an admin keeps their
 * tier even if an automatic tier's range would claim them; see the is_manual
 * column's comment in db_schema.xml.
 */
final class AssignmentMode
{
    public const MANUAL = 'manual';

    public const AUTOMATIC = 'automatic';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::MANUAL, self::AUTOMATIC];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function label(string $value): Phrase
    {
        return match ($value) {
            self::MANUAL => __('Assigned manually'),
            self::AUTOMATIC => __('Assigned automatically by order value'),
            default => __('Unknown'),
        };
    }
}
