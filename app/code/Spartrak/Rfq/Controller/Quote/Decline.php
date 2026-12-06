<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Framework\Controller\Result\Redirect;
use Spartrak\Rfq\Model\Request;

/**
 * «ارفض العرض» (B6), with the optional reason B7 shows.
 */
class Decline extends AbstractQuoteAction
{
    protected function act(Request $request): Redirect
    {
        $this->actions->decline($request, (string) $this->getRequest()->getParam('reason', ''));

        return $this->toQuote((int) $request->getId());
    }
}
