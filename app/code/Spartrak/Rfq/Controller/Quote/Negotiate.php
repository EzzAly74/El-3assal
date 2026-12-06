<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Framework\Controller\Result\Redirect;
use Spartrak\Rfq\Model\Request;

/**
 * «إرسال الطلب» in the D2 dialog: the one better-price request.
 */
class Negotiate extends AbstractQuoteAction
{
    protected function act(Request $request): Redirect
    {
        $this->actions->requestBetterPrice($request, (string) $this->getRequest()->getParam('note', ''));

        return $this->toQuote((int) $request->getId());
    }
}
