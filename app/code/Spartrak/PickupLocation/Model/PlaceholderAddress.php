<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Quote\Api\Data\AddressInterface;

/**
 * Tells an address a PERSON supplied from the empty one Magento builds when
 * there is nothing to supply.
 *
 * ===========================================================================
 * WHY THIS IS ONE CLASS AND NOT A PRIVATE METHOD IN TWO PLUGINS
 * ===========================================================================
 * Two different points in the checkout have to ask the same question about a
 * pickup order, because the browser sends the same empty address twice:
 *
 *   ApplyPickupLocation          at the shipping step, to decide whether the
 *                                billing address may be filled in from the
 *                                chosen branch or depot;
 *   KeepPickupBillingAddress     at place-order, to decide whether the billing
 *                                address being posted is worth keeping.
 *
 * "Is this a real address?" is one rule, and a rule that lives in two places
 * drifts (CLAUDE.md section 9).
 *
 * ===========================================================================
 * WHAT MAKES AN ADDRESS A PLACEHOLDER
 * ===========================================================================
 * A shopper with an empty address book gets an address object all the same:
 * Magento_Checkout/js/model/checkout-data-resolver::applyShippingAddress falls
 * back to new-customer-address, which carries the store's `defaultCountryId`
 * and, when one is configured, `defaultRegionId` — and nothing else.
 *
 * So a COUNTRY proves nothing; every placeholder has one. A street and a city
 * are what nobody gets for free — they are only ever there because a person
 * typed them or picked an address that had them. That is the test.
 */
class PlaceholderAddress
{
    /**
     * True when this is Magento's empty address rather than one a person gave.
     */
    public function isPlaceholder(?AddressInterface $address): bool
    {
        if ($address === null) {
            return true;
        }

        $street = $address->getStreet();
        $hasStreet = is_array($street) && trim(implode('', $street)) !== '';

        return !$hasStreet || trim((string) $address->getCity()) === '';
    }
}
