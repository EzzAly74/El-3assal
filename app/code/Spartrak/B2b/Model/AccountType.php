<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\Phrase;

/**
 * The two B2B audiences, and the absence of one.
 *
 * WHY STRINGS AND NOT EAV SELECT OPTIONS
 * ======================================
 * `b2b_account_type` is a varchar attribute with a source model, not a select
 * attribute backed by eav_attribute_option rows. The stored value is therefore
 * the literal 'company' / 'distributor' rather than an option id that differs
 * per environment.
 *
 * That matters more than it looks. Spartrak_B2bPricing's price-index modifier
 * writes set-based SQL against the customer group this value derives, and the
 * Excel exports the client lives in show the value itself. An option id would
 * make both of those depend on a number that is 37 on staging and 41 on
 * production — the classic way a pricing bug survives every test and appears
 * only live.
 *
 * RETAIL IS AN EMPTY VALUE, NOT A THIRD TYPE
 * ==========================================
 * A shopper with no B2B application has no `b2b_account_type` at all. Adding a
 * 'retail' member would mean backfilling 100% of existing customers with a
 * value that says nothing, and every "is this a business account?" check would
 * have to compare against it instead of simply asking whether the field is
 * set.
 */
final class AccountType
{
    public const COMPANY = 'company';

    public const DISTRIBUTOR = 'distributor';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::COMPANY, self::DISTRIBUTOR];
    }

    /**
     * Is this value one of the two business audiences?
     *
     * Null, '' and anything unrecognised are all "retail" — the storefront must
     * never hand B2B pricing to an account whose type it cannot name.
     */
    public static function isB2b(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function label(string $value): Phrase
    {
        return match ($value) {
            self::COMPANY => __('Company'),
            self::DISTRIBUTOR => __('Distributor'),
            default => __('Retail'),
        };
    }
}
