<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Spartrak\Rfq\Model\Cart\QuotedLine;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;

/**
 * What a cart line template needs to show a quoted line as quoted: its fixed
 * quantity, and the quotation it came from with a link back to it — where the
 * customer goes to ask for a different quantity (Model\Cart\QuotedLine).
 *
 * The quotation numbers of every quoted line in the cart are read in ONE query
 * the first time any line asks, not once per line.
 */
class QuotedCartLine implements ArgumentInterface
{
    /** @var array<int, string>|null request id => increment id, per cart */
    private ?array $numbers = null;

    public function __construct(
        private readonly QuotedLine $quotedLine,
        private readonly RequestResource $requestResource,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @return array{qty: float, number: string, url: string}|null null for an ordinary line
     */
    public function forItem(AbstractItem $item): ?array
    {
        $qty = $this->quotedLine->lockedQty($item);
        $requestId = (int) $item->getData(QuotedLine::REQUEST_FIELD);

        if ($qty === null || $requestId <= 0) {
            return null;
        }

        $numbers = $this->numbers($item);

        return [
            'qty' => $qty,
            'number' => $numbers[$requestId] ?? '',
            'url' => $this->url->getUrl('rfq/quote/view', ['id' => $requestId, '_secure' => true]),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function numbers(AbstractItem $item): array
    {
        if ($this->numbers !== null) {
            return $this->numbers;
        }

        $requestIds = [];
        foreach ($item->getQuote()->getAllVisibleItems() as $line) {
            $requestId = (int) $line->getData(QuotedLine::REQUEST_FIELD);
            if ($requestId > 0 && $this->quotedLine->isLocked($line)) {
                $requestIds[$requestId] = $requestId;
            }
        }

        return $this->numbers = $this->requestResource->incrementIds(array_values($requestIds));
    }
}
