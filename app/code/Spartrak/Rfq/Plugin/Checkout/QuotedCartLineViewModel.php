<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Plugin\Checkout;

use Magento\Checkout\Block\Cart\Item\Renderer;
use Spartrak\Rfq\ViewModel\QuotedCartLine;

/**
 * Hands every cart line renderer `quoted_line_view_model`, the way
 * Spartrak\Checkout\Plugin\Checkout\CartItemViewModels hands it the others
 * (that class explains why a plugin on the base renderer, and not layout or a
 * di.xml `data` argument). The theme's cart line template reads it; without
 * this module it is null and every line is an ordinary one.
 */
class QuotedCartLineViewModel
{
    public const KEY = 'quoted_line_view_model';

    public function __construct(
        private readonly QuotedCartLine $quotedCartLine
    ) {
    }

    public function beforeToHtml(Renderer $subject): void
    {
        if ($subject->getData(self::KEY) === null) {
            $subject->setData(self::KEY, $this->quotedCartLine);
        }
    }
}
