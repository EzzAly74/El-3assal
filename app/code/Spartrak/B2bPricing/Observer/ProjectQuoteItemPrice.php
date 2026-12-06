<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Observer;

use Magento\Catalog\Model\Product;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\B2bPricing\Model\Price\Projector;

/**
 * A quote item's product, priced for the QUOTE's customer group.
 *
 * `sales_quote_item_set_product` fires whenever a quote item is given its
 * product — adding to the cart, and every time the quote's items are loaded
 * (Quote\Item\Collection::_assignProducts). Registered in every area because
 * the cart is re-totalled through REST, where the storefront observer does
 * not run; without this a business cart re-totalled by the shipping estimator
 * or the checkout fell back to retail prices.
 *
 * The group is the one Quote\Item::setProduct() stamps on the product from
 * the quote just before dispatching — the same value Magento_CatalogRule's
 * ProcessFrontFinalPriceObserver prices by. A product with no group stamped
 * belongs to no quote yet and is left alone. A product already projected for
 * that group at load time is skipped (Projector::projectAll()).
 *
 * Quote item products are never saved, so projecting them outside the
 * storefront cannot write a shopper's price back into the catalogue.
 */
class ProjectQuoteItemPrice implements ObserverInterface
{
    public function __construct(
        private readonly Projector $projector
    ) {
    }

    public function execute(Observer $observer): void
    {
        $product = $observer->getEvent()->getData('product');

        if (!$product instanceof Product || !$product->hasData('customer_group_id')) {
            return;
        }

        $this->projector->projectAll([$product], (int) $product->getData('customer_group_id'));
    }
}
