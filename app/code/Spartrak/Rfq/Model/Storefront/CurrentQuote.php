<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Storefront;

use Spartrak\Rfq\Model\Request;

/**
 * The quotation the quote page's controller loaded (and checked against its
 * owner), handed to the view model so the page loads it once. A shared
 * instance; set by Controller\Quote\View only.
 */
class CurrentQuote
{
    private ?Request $request = null;

    public function set(Request $request): void
    {
        $this->request = $request;
    }

    public function get(): ?Request
    {
        return $this->request;
    }
}
