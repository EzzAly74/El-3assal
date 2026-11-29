<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Price;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2bPricing\Model\Price\Audience;

/**
 * The attribute codes are built, not listed, so that the setup patch, the
 * index query and the runtime projection cannot name different strings. This
 * file pins the strings themselves — a change here is a migration, because
 * existing rows in catalog_product_entity_decimal are keyed to the old codes.
 *
 * @covers \Spartrak\B2bPricing\Model\Price\Audience
 */
class AudienceTest extends TestCase
{
    public function testTheEightAttributeCodesAreExactlyThese(): void
    {
        self::assertSame(
            [
                'b2b_company_price',
                'b2b_company_special_price',
                'b2b_company_special_from_date',
                'b2b_company_special_to_date',
                'b2b_distributor_price',
                'b2b_distributor_special_price',
                'b2b_distributor_special_from_date',
                'b2b_distributor_special_to_date',
            ],
            Audience::allAttributes()
        );
    }

    public function testEachAudienceReadsItsOwnTierGroupColumn(): void
    {
        self::assertSame('group_company_id', Audience::tierGroupColumn(AccountType::COMPANY));
        self::assertSame('group_distributor_id', Audience::tierGroupColumn(AccountType::DISTRIBUTOR));
    }

    /**
     * A retail shopper has no price list, and asking for one is a programming
     * error rather than a condition to handle quietly — returning something
     * plausible would mean building an attribute code that does not exist and
     * silently reading null from it.
     */
    public function testARetailAudienceHasNoPriceList(): void
    {
        $this->expectException(LocalizedException::class);

        Audience::priceAttribute('');
    }

    public function testAnUnknownAudienceIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        Audience::tierGroupColumn('wholesaler');
    }
}
