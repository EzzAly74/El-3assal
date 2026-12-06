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
 *   (none)   → draft      the storefront wizard created the account (Step 2)
 *                         or a signed-in shopper picked a type (Step 1)
 *   draft    → pending    the shopper submitted Step 4
 *   pending  → approved   the normal path
 *   pending  → rejected   changes requested: sent back to the applicant, who
 *                         edits it in place and sends it again
 *   pending  → declined   refused for good ("Reject"): a reason is required
 *                         and emailed; the customer stays at retail prices
 *   approved → rejected   revoking an account that should no longer buy at
 *                         B2B prices (the group falls back to retail)
 *   rejected → approved   re-opening a refused application
 *
 * There is no transition BACK to pending. "Pending" means nobody has looked
 * yet; once someone has, that is no longer true, and a queue that can be
 * re-entered is a queue an admin can lose work in.
 *
 * DRAFT IS NOT AN APPLICATION
 * ===========================
 * Figma's wizard creates the account at Step 2 and lets the shopper leave and
 * "finish the business-account request from your account at any time" (frame
 * 2g). Until Step 4 is submitted there is nothing for anyone to review: the
 * required details and documents may not exist yet. So a draft is visible in
 * the admin (support can see who started) but cannot be decided —
 * AccountReader::isSubmitted() is the single check every review path uses.
 * Like pending, it leaves the customer in the retail group.
 */
final class ApplicationStatus
{
    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    /** Sent back for changes (the admin's "Request changes"). */
    public const REJECTED = 'rejected';

    /** Refused for good (the admin's "Reject"), with a reason. */
    public const DECLINED = 'declined';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::DRAFT, self::PENDING, self::APPROVED, self::REJECTED, self::DECLINED];
    }

    /**
     * The statuses an admin can decide on. Everything except a draft.
     *
     * @return string[]
     */
    public static function submitted(): array
    {
        return [self::PENDING, self::APPROVED, self::REJECTED, self::DECLINED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function label(string $value): Phrase
    {
        return match ($value) {
            self::DRAFT => __('Draft (not submitted)'),
            self::PENDING => __('Pending review'),
            self::APPROVED => __('Approved'),
            self::REJECTED => __('Changes requested'),
            self::DECLINED => __('Rejected'),
            default => __('Not applicable'),
        };
    }
}
