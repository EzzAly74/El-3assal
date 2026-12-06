<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\Rfq\Model\Access;

/**
 * The ways in: the «طلب عرض سعر» card on «حساب الأعمال» (Figma A0) and the
 * «عروض الأسعار» rail link. Both exist for an approved business account only.
 */
class Entry implements ArgumentInterface
{
    public function __construct(
        private readonly Access $access,
        private readonly UrlInterface $url
    ) {
    }

    public function isAllowed(): bool
    {
        return $this->access->isAllowed();
    }

    public function getCreateUrl(): string
    {
        return $this->url->getUrl('rfq/request/create', ['_secure' => true]);
    }

    public function getListUrl(): string
    {
        return $this->url->getUrl('rfq/quote', ['_secure' => true]);
    }
}
