<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Plugin\Checkout;

use Magento\Checkout\Block\Cart\Item\Renderer;
use Spartrak\B2bPricing\ViewModel\BusinessQuantity;

/**
 * Hands every cart line renderer `business_quantity`, the same view model the
 * product page's buy box reads, so a business shopper gets the Figma B2B
 * quantity stepper (1606:117311, 148x48) in the cart as well as on the PDP —
 * a number they can type (250) instead of a dropdown listing every quantity
 * up to it. Same pattern and reasoning as
 * Spartrak\Checkout\Plugin\Checkout\CartItemViewModels.
 */
class BusinessQuantityViewModel
{
    public const KEY = 'business_quantity';

    public function __construct(
        private readonly BusinessQuantity $businessQuantity
    ) {
    }

    public function beforeToHtml(Renderer $subject): void
    {
        if ($subject->getData(self::KEY) === null) {
            $subject->setData(self::KEY, $this->businessQuantity);
        }
    }
}
