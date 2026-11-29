<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\AccountType;

/**
 * The four product attributes that make up one audience's price list.
 *
 * Six prices per product, in three pairs:
 *
 *   b2c          price                      special_price
 *   company      b2b_company_price          b2b_company_special_price
 *   distributor  b2b_distributor_price      b2b_distributor_special_price
 *
 * plus a scheduling window on each B2B special, mirroring the one Magento
 * gives the retail special.
 *
 * WHY THE CODES ARE BUILT RATHER THAN LISTED
 * ==========================================
 * The setup patch that creates these attributes, the price-index modifier
 * that reads them in SQL, and the runtime projection that reads them off a
 * loaded product all have to name the same eight strings. Three hand-written
 * lists would be three chances to typo one — and a mistyped attribute code
 * does not throw, it reads as "this product has no B2B price", which is a
 * silent wrong price rather than an error.
 *
 * Built from the audience value instead, in one place, so the three callers
 * cannot disagree.
 */
final class Audience
{
    private const PREFIX = 'b2b_';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return AccountType::all();
    }

    /**
     * @throws LocalizedException
     */
    public static function priceAttribute(string $accountType): string
    {
        return self::code($accountType, 'price');
    }

    /**
     * @throws LocalizedException
     */
    public static function specialPriceAttribute(string $accountType): string
    {
        return self::code($accountType, 'special_price');
    }

    /**
     * @throws LocalizedException
     */
    public static function specialFromAttribute(string $accountType): string
    {
        return self::code($accountType, 'special_from_date');
    }

    /**
     * @throws LocalizedException
     */
    public static function specialToAttribute(string $accountType): string
    {
        return self::code($accountType, 'special_to_date');
    }

    /**
     * Every attribute code this feature owns, for the setup patch and for
     * tests that assert the three readers stay in step.
     *
     * @return string[]
     */
    public static function allAttributes(): array
    {
        $codes = [];

        foreach (self::all() as $accountType) {
            $codes[] = self::priceAttribute($accountType);
            $codes[] = self::specialPriceAttribute($accountType);
            $codes[] = self::specialFromAttribute($accountType);
            $codes[] = self::specialToAttribute($accountType);
        }

        return $codes;
    }

    /**
     * The column on spartrak_b2b_tier that holds this audience's provisioned
     * customer group.
     *
     * @throws LocalizedException
     */
    public static function tierGroupColumn(string $accountType): string
    {
        self::assertKnown($accountType);

        return $accountType === AccountType::COMPANY
            ? 'group_company_id'
            : 'group_distributor_id';
    }

    /**
     * @throws LocalizedException
     */
    private static function code(string $accountType, string $suffix): string
    {
        self::assertKnown($accountType);

        return self::PREFIX . $accountType . '_' . $suffix;
    }

    /**
     * @throws LocalizedException
     */
    private static function assertKnown(string $accountType): void
    {
        if (!AccountType::isB2b($accountType)) {
            throw new LocalizedException(
                __('"%1" is not a B2B account type, so it has no price list.', $accountType)
            );
        }
    }
}
