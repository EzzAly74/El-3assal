<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\Phrase;

/**
 * Where a B2B application stands.
 *
 * Only APPROVED unlocks B2B pricing. A pending or rejected applicant keeps
 * shopping at retail prices — they are a customer either way, and there is no
 * revenue in locking them out while the paperwork is read.
 *
 * TRANSITIONS
 * ===========
 *   pending  → approved   the normal path
 *   pending  → rejected   paperwork refused
 *   approved → rejected   revoking an account that should no longer buy at
 *                         B2B prices (the group falls back to retail)
 *   rejected → approved   re-opening a refused application
 *
 * There is no transition BACK to pending. "Pending" means nobody has looked
 * yet; once someone has, that is no longer true, and a queue that can be
 * re-entered is a queue an admin can lose work in.
 */
final class ApplicationStatus
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::PENDING, self::APPROVED, self::REJECTED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function label(string $value): Phrase
    {
        return match ($value) {
            self::PENDING => __('Pending review'),
            self::APPROVED => __('Approved'),
            self::REJECTED => __('Rejected'),
            default => __('Not applicable'),
        };
    }
}
