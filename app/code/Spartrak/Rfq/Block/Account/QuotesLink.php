<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Block\Account;

use Magento\Customer\Block\Account\SortLink;
use Magento\Framework\App\DefaultPathInterface;
use Magento\Framework\View\Element\Template\Context;
use Spartrak\Rfq\Model\Access;

/**
 * «عروض الأسعار» in the account rail (Figma "Menu · Quotes", 1680:86659):
 * the theme's own link template and sorting, drawn only for an approved
 * business account. Everyone else never sees a link to a page they would be
 * turned away from.
 */
class QuotesLink extends SortLink
{
    public function __construct(
        Context $context,
        DefaultPathInterface $defaultPath,
        private readonly Access $access,
        array $data = []
    ) {
        parent::__construct($context, $defaultPath, $data);
    }

    /**
     * @inheritDoc
     */
    protected function _toHtml()
    {
        return $this->access->isAllowed() ? parent::_toHtml() : '';
    }
}
