<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Framework\Controller\Result\Redirect;
use Spartrak\Rfq\Model\Request;

/**
 * «تطبيق» / «إزالة» on the coupon card (D4 → D4·a): a preview of the saving,
 * carried to the cart's coupon box on accept.
 */
class Coupon extends AbstractQuoteAction
{
    protected function act(Request $request): Redirect
    {
        $this->actions->setCouponApplied($request, (bool) $this->getRequest()->getParam('apply'));

        return $this->toQuote((int) $request->getId());
    }
}
