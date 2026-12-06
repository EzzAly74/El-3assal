<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Block\Cart;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Spartrak\Rfq\Model\Storefront\Flash;

/**
 * The cart's «وافقت على عرض السعر Q-1045» alert (Figma C1), once, right after
 * accepting; C2 (the cart edited later) no longer shows it.
 *
 * A block rather than a view model for one reason: the alert's few rules
 * live in spartrak-rfq.css, and only a block can add that stylesheet to the
 * page head while the layout is built — so the cart loads it on the one view
 * that shows the alert, and never otherwise.
 */
class AcceptedAlert extends Template
{
    private string $number = '';

    public function __construct(
        Context $context,
        private readonly Flash $flash,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getAcceptedNumber(): string
    {
        return $this->number;
    }

    /**
     * @inheritDoc
     */
    protected function _prepareLayout()
    {
        $this->number = $this->flash->consume(Flash::ACCEPTED);

        if ($this->number !== '') {
            $this->pageConfig->addPageAsset('css/spartrak-rfq.css');
        }

        return parent::_prepareLayout();
    }

    /**
     * @inheritDoc
     */
    protected function _toHtml()
    {
        return $this->number === '' ? '' : parent::_toHtml();
    }
}
