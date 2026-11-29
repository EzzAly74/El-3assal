<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\AccountType;

/**
 * The one product attribute that holds an audience's price.
 *
 * FOUR PRICES PER PRODUCT, NOT SIX
 * ================================
 *
 *   price                    the list price, the same for everybody
 *   special_price            the retail offer, with Magento's own window
 *   b2b_company_price        what a company pays
 *   b2b_distributor_price    what a distributor pays
 *
 * A business price is a NEGOTIATED NET FIGURE, not a scheduled campaign, so
 * it carries no from/to dates. It behaves as that audience's special: the
 * list price is what gets struck through, their own price is what they pay.
 *
 * The earlier design gave each audience its own original AND special with a
 * scheduling window — eight attributes. The client does not run time-limited
 * B2B campaigns, and eight attributes cost eight columns in the Excel round
 * trip, eight fields on the product form and eight joins in the index query
 * for a capability nobody uses. Should a scheduled B2B offer ever be needed,
 * a catalog price rule aimed at the B2B customer groups is the mechanism —
 * see the index modifier's note on rule ordering.
 *
 * WHY THE CODE IS BUILT RATHER THAN WRITTEN OUT
 * =============================================
 * The setup patch that creates the attribute, the price-index modifier that
 * reads it in SQL and the runtime projection that reads it off a loaded
 * product all have to name the same string. Three hand-written copies would
 * be three chances to typo one — and a mistyped attribute code does not
 * throw, it reads as "this product has no B2B price", which is a silently
 * wrong price rather than an error.
 */
final class Audience
{
    private const PREFIX = 'b2b_';

    private const SUFFIX = '_price';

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
        self::assertKnown($accountType);

        return self::PREFIX . $accountType . self::SUFFIX;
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
    private static function assertKnown(string $accountType): void
    {
        if (!AccountType::isB2b($accountType)) {
            throw new LocalizedException(
                __('"%1" is not a B2B account type, so it has no price list.', $accountType)
            );
        }
    }
}
