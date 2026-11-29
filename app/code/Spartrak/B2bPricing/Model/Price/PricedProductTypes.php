<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Catalog\Model\Product\Type;
use Magento\Downloadable\Model\Product\Type as DownloadableType;

/**
 * The product types that carry a price of their own, and therefore the ones
 * B2B pricing touches.
 *
 * A composite product — configurable, bundle, grouped — has no price of its
 * own: its index row is AGGREGATED from its children, and its storefront
 * price is read from them too. Since every child is itself one of the types
 * below and is repriced in its own right, applying the audience price or the
 * tier percentage to the parent as well would apply the discount twice.
 *
 * One list, used by both the index modifier (in SQL) and the runtime
 * projection (in PHP), because "which products does this feature touch?" has
 * to have exactly one answer — the two disagreeing is precisely the drift
 * that makes a listing and a product page show different prices.
 */
final class PricedProductTypes
{
    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            Type::TYPE_SIMPLE,
            Type::TYPE_VIRTUAL,
            // Named through the constant where the module is present and as a
            // literal otherwise: Magento_Downloadable is optional, and this
            // list must not make it a hard dependency of B2B pricing.
            class_exists(DownloadableType::class) ? DownloadableType::TYPE_DOWNLOADABLE : 'downloadable',
        ];
    }

    public static function includes(?string $typeId): bool
    {
        return $typeId !== null && in_array($typeId, self::all(), true);
    }
}
