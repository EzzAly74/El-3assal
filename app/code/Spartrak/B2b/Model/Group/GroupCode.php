<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\AccountType;

/**
 * Builds — and recognises — the customer group codes this feature owns.
 *
 * WHY THE GROUP CARRIES THE AUDIENCE AND THE TIER
 * ===============================================
 * catalog_product_index_price is keyed by (entity_id, customer_group_id,
 * website_id), and that table is what price sorting, the layered-navigation
 * price filter, the price facet and every product card's min/max price read.
 * Putting the audience and the tier INTO the group is what lets a B2B price be
 * a normal indexed price instead of a render-time calculation that sorting and
 * filtering would never see. See .claude/b2b-implementation-plan.md §2.
 *
 * THE 32-CHARACTER CEILING
 * ========================
 * customer_group.customer_group_code is varchar(32)
 * (vendor/magento/module-customer/etc/db_schema.xml:426). 'B2B Distributor-'
 * is 16 of those, which is exactly why a tier code is capped at 16 — see
 * MAX_TIER_CODE_LENGTH, which Spartrak_B2bPricing validates against when a
 * tier is saved. Discovering the ceiling at group-creation time instead would
 * mean a tier that saves and then silently has no pricing.
 */
final class GroupCode
{
    public const COMPANY_BASE = 'B2B Company';

    public const DISTRIBUTOR_BASE = 'B2B Distributor';

    public const TIER_SEPARATOR = '-';

    /** 32 (column width) − 15 ('B2B Distributor') − 1 (separator). */
    public const MAX_TIER_CODE_LENGTH = 16;

    private function __construct()
    {
    }

    /**
     * The group an approved customer of this type sits in while they have no
     * tier.
     *
     * @throws LocalizedException
     */
    public static function base(string $accountType): string
    {
        return match ($accountType) {
            AccountType::COMPANY => self::COMPANY_BASE,
            AccountType::DISTRIBUTOR => self::DISTRIBUTOR_BASE,
            default => throw new LocalizedException(
                __('"%1" is not a B2B account type.', $accountType)
            ),
        };
    }

    /**
     * @throws LocalizedException
     */
    public static function forTier(string $accountType, string $tierCode): string
    {
        if ($tierCode === '') {
            throw new LocalizedException(__('A tier code cannot be empty.'));
        }

        if (strlen($tierCode) > self::MAX_TIER_CODE_LENGTH) {
            throw new LocalizedException(
                __(
                    'A tier code may be at most %1 characters so its customer group code fits in 32.',
                    self::MAX_TIER_CODE_LENGTH
                )
            );
        }

        return self::base($accountType) . self::TIER_SEPARATOR . $tierCode;
    }

    /**
     * Is this group one of ours — created, renamed and removed by the B2B
     * modules rather than by an admin?
     *
     * Deliberately a prefix test rather than a lookup: the plugin that
     * protects these groups runs on every customer-group save and delete, and
     * must not need a query to decide. 'B2B Company' matches both the base
     * group and every 'B2B Company-{tier}'.
     */
    public static function isManaged(string $groupCode): bool
    {
        return str_starts_with($groupCode, self::COMPANY_BASE)
            || str_starts_with($groupCode, self::DISTRIBUTOR_BASE);
    }
}
