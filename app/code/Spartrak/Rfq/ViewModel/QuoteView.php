<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Phrase;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\Rfq\Model\Config;
use Spartrak\Rfq\Model\Item;
use Spartrak\Rfq\Model\QuoteMath;
use Spartrak\Rfq\Model\Request;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\ResourceModel\File as FileResource;
use Spartrak\Rfq\Model\ResourceModel\Message;
use Spartrak\Rfq\Model\Status;
use Spartrak\Rfq\Model\Storefront\CurrentQuote;
use Spartrak\Rfq\Model\Storefront\Format;
use Spartrak\Rfq\Model\Storefront\Pager;

/**
 * One quotation (Figma B2–B7, D1–D5): what each state shows, decided here so
 * the template only draws it.
 *
 *   state              pill           band                       actions
 *   in_review          قيد المراجعة   —                          —
 *   ready              جاهز           green «عرض السعر جاهز»      accept, better price (once), decline
 *   ready + coupon     جاهز           green «وصلك خصم إضافي»      coupon card, accept, decline
 *     … applied        جاهز           green «الكوبون اتطبق»
 *   ready + kept       جاهز           grey «ده أفضل سعر …»        accept, decline
 *   negotiating        قيد المراجعة   yellow «تتم مراجعة …»       accept, decline
 *   accepted           تم القبول      green «وافقت على العرض ده»  go to cart
 *   declined           تم الرفض       red «رفضت العرض ده»         new request
 */
class QuoteView implements ArgumentInterface
{
    /** @var Item[]|null */
    private ?array $items = null;

    public function __construct(
        private readonly CurrentQuote $currentQuote,
        private readonly RequestRepository $repository,
        private readonly FileResource $fileResource,
        private readonly Message $messages,
        private readonly QuoteMath $math,
        private readonly Config $config,
        private readonly Format $format,
        private readonly RequestInterface $httpRequest,
        private readonly UrlInterface $url
    ) {
    }

    public function getQuote(): ?Request
    {
        return $this->currentQuote->get();
    }

    public function getNumber(): string
    {
        return (string) $this->getQuote()?->getIncrementId();
    }

    public function getStatus(): string
    {
        return (string) $this->getQuote()?->getStatus();
    }

    /**
     * @return array{label: Phrase, modifier: string}
     */
    public function getPill(): array
    {
        return Pill::for($this->getStatus());
    }

    public function getSentLine(): string
    {
        return (string) __('Sent on %1', $this->format->date($this->getQuote()?->getData('submitted_at')));
    }

    /**
     * @return array{modifier: string, title: Phrase, body: Phrase}|null
     */
    public function getBand(): ?array
    {
        $quote = $this->getQuote();

        if ($quote === null) {
            return null;
        }

        return match ($quote->getStatus()) {
            Status::NEGOTIATING => [
                'modifier' => 'yellow',
                'title' => __('Your request for a better price is being reviewed'),
                'body' => __('The sales team is reviewing your note and will email you when we answer. You can accept the current price at any time.'),
            ],
            Status::ACCEPTED => [
                'modifier' => 'green',
                'title' => __('You accepted this quotation'),
                'body' => __('The parts were added to your cart on %1 at the quoted price. The discount applies to the quoted parts only.', $this->format->date($quote->getData('accepted_at'))),
            ],
            Status::DECLINED => [
                'modifier' => 'red',
                'title' => __('You declined this quotation'),
                'body' => __('You declined it on %1. You can request a new quotation at any time.', $this->format->date($quote->getData('declined_at'))),
            ],
            Status::READY => $this->readyBand($quote),
            default => null,
        };
    }

    public function isPriced(): bool
    {
        return !in_array($this->getStatus(), [Status::IN_REVIEW, ''], true);
    }

    public function getItemsCount(): int
    {
        return (int) $this->getQuote()?->getData('items_count');
    }

    /**
     * This page of lines (Figma B3 table), formatted.
     *
     * @return array<int, array{part_number: string, sku: string, name: string, qty: string, available: bool, original: string, net: string, struck: bool, discount: string, total: string}>
     */
    public function getLines(): array
    {
        $pager = $this->getLinePager();
        $pageSize = $this->linesPerPage();
        $slice = array_slice($this->items(), ($pager['page'] - 1) * $pageSize, $pageSize);

        return array_map(function (Item $item): array {
            $available = $item->isAvailable() && $item->getData('unit_price') !== null;
            $percent = $item->getDiscountPercent();

            return [
                'part_number' => (string) $item->getData('part_number'),
                'sku' => (string) $item->getData('sku'),
                'name' => (string) $item->getData('name'),
                'qty' => $this->format->quantity($item->getQty()),
                'available' => $available,
                'original' => $available ? $this->format->number($item->getOriginalPrice()) : '',
                'net' => $available ? $this->format->number($item->getUnitPrice()) : '',
                'struck' => $available && $percent > 0,
                'discount' => $available && $percent > 0 ? $this->format->percent($percent) : '',
                'total' => $available ? $this->format->number($item->getRowTotal()) : '',
            ];
        }, $slice);
    }

    /**
     * @return array{page: int, pages: int, from: int, to: int, total: int}
     */
    public function getLinePager(): array
    {
        return Pager::state((int) $this->httpRequest->getParam('p', 1), $this->linesPerPage(), count($this->items()));
    }

    /**
     * @return int[]
     */
    public function getLinePageNumbers(): array
    {
        $pager = $this->getLinePager();

        return Pager::numbers($pager['page'], $pager['pages']);
    }

    public function getLinePageUrl(int $page): string
    {
        return $this->url->getUrl('rfq/quote/view', [
            'id' => (int) $this->getQuote()?->getId(),
            '_secure' => true,
            '_query' => $page > 1 ? ['p' => $page] : [],
            '_fragment' => 'spartrak-rfq-lines',
        ]);
    }

    /**
     * @return array<int, string> page number => URL, every page
     */
    public function getLinePageUrls(): array
    {
        $urls = [];
        $pages = $this->getLinePager()['pages'];

        for ($page = 1; $page <= $pages; $page++) {
            $urls[$page] = $this->getLinePageUrl($page);
        }

        return $urls;
    }

    /**
     * «ملخص العرض» (B3; D4·a adds the coupon row).
     *
     * @return array{rows: array<int, array{label: Phrase, value: string, modifier: string}>, total: string}
     */
    public function getSummary(): array
    {
        $quote = $this->getQuote();

        if ($quote === null) {
            return ['rows' => [], 'total' => ''];
        }

        $total = $quote->getGrandTotal();
        $rows = [
            ['label' => __('Total before discount'), 'value' => $this->format->money($quote->getSubtotalOriginal()), 'modifier' => ''],
            ['label' => __('Quotation discount'), 'value' => $this->format->money($quote->getDiscountAmount()), 'modifier' => 'saving'],
        ];

        if ($this->isCouponApplied()) {
            $coupon = $this->math->couponAmount($total, $quote->getCouponPercent());
            $rows[] = [
                'label' => __('Discount coupon (%1)', $this->format->percent($quote->getCouponPercent())),
                'value' => $this->format->money($coupon),
                'modifier' => 'saving',
            ];
            $total -= $coupon;
        }

        $rows[] = [
            'label' => __('Shipping'),
            'value' => $quote->hasFreeShipping() ? (string) __('Free') : (string) __('Calculated in the cart'),
            'modifier' => '',
        ];

        return ['rows' => $rows, 'total' => $this->format->money($total)];
    }

    /**
     * The sales team's note as the B3 alert — until a better price is
     * requested; from then on it is part of the timeline (D3).
     */
    public function getSalesNote(): string
    {
        $quote = $this->getQuote();

        return $quote === null || $quote->isNegotiationUsed() || !$this->isPriced()
            ? ''
            : (string) $quote->getData('sales_note');
    }

    public function canAccept(): bool
    {
        return in_array($this->getStatus(), [Status::READY, Status::NEGOTIATING], true);
    }

    public function canDecline(): bool
    {
        return $this->canAccept();
    }

    public function canNegotiate(): bool
    {
        $quote = $this->getQuote();

        return $quote !== null && $quote->getStatus() === Status::READY && !$quote->isNegotiationUsed();
    }

    /**
     * «كوبون خصم ليك» (D4 / D4·a), while the quotation is still open.
     *
     * @return array{code: string, offer: Phrase, footer: Phrase, applied: bool, saving: Phrase}|null
     */
    public function getCoupon(): ?array
    {
        $quote = $this->getQuote();

        if ($quote === null || $quote->getStatus() !== Status::READY || $quote->getCouponCode() === null) {
            return null;
        }

        $percent = $this->format->percent($quote->getCouponPercent());

        return [
            'code' => (string) $quote->getCouponCode(),
            'offer' => __('Extra %1 off', $percent),
            'footer' => __('Valid until %1 · for your account only', $this->format->day($quote->getData('coupon_expires_at'))),
            'applied' => $this->isCouponApplied(),
            'saving' => __('Applied — you saved %1', $this->format->money($this->couponSaving())),
        ];
    }

    /**
     * @return array{request: array{name: string, url: string}|null, quotation: array{name: string, url: string}|null}
     */
    public function getFiles(): array
    {
        $quote = $this->getQuote();
        $files = $quote === null ? [] : $this->fileResource->forRequest((int) $quote->getId());
        $link = fn (array $file): array => [
            'name' => (string) $file['original_name'],
            'url' => $this->url->getUrl('rfq/file/download', ['id' => (int) $file['file_id'], '_secure' => true]),
        ];

        return [
            'request' => isset($files[FileResource::TYPE_REQUEST]) ? $link($files[FileResource::TYPE_REQUEST]) : null,
            'quotation' => $this->isPriced() && isset($files[FileResource::TYPE_QUOTATION])
                ? $link($files[FileResource::TYPE_QUOTATION])
                : null,
        ];
    }

    /**
     * Before a better price is requested: «ملاحظاتك», the customer's note.
     */
    public function getCustomerNote(): string
    {
        return (string) $this->getQuote()?->getData('customer_note');
    }

    /**
     * From the better-price request on: the «الملاحظات» timeline (D3–D5).
     *
     * @return array<int, array{title: Phrase, body: string, sales: bool}>
     */
    public function getTimeline(): array
    {
        $quote = $this->getQuote();

        if ($quote === null || !$quote->isNegotiationUsed()) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'title' => match ($row['kind']) {
                'note' => __('Your note'),
                'negotiation' => __('Better price request'),
                default => __('Sales team'),
            },
            'body' => $row['body'],
            'sales' => $row['author'] === 'sales',
        ], $this->messages->forRequest((int) $quote->getId()));
    }

    public function getDeclineReason(): string
    {
        return $this->getStatus() === Status::DECLINED ? (string) $this->getQuote()?->getData('decline_reason') : '';
    }

    public function getActionUrl(string $action): string
    {
        return $this->url->getUrl('rfq/quote/' . $action, ['_secure' => true]);
    }

    public function getListUrl(): string
    {
        return $this->url->getUrl('rfq/quote', ['_secure' => true]);
    }

    public function getCartUrl(): string
    {
        return $this->url->getUrl('checkout/cart', ['_secure' => true]);
    }

    public function getCreateUrl(): string
    {
        return $this->url->getUrl('rfq/request/create', ['_secure' => true]);
    }

    /**
     * @return array{modifier: string, title: Phrase, body: Phrase}
     */
    private function readyBand(Request $quote): array
    {
        if ($quote->getNegotiationOutcome() === Request::OUTCOME_PRICE_KEPT) {
            return [
                'modifier' => 'grey',
                'title' => __('This is the best price we can offer'),
                'body' => __('We reviewed your request and could not lower the price further. You can accept the quotation or decline it.'),
            ];
        }

        if ($quote->getNegotiationOutcome() === Request::OUTCOME_COUPON && $quote->getCouponCode() !== null) {
            return $this->isCouponApplied()
                ? [
                    'modifier' => 'green',
                    'title' => __('The coupon is applied'),
                    'body' => __('You saved %1 more. When you accept, the parts go to your cart at the new price.', $this->format->money($this->couponSaving())),
                ]
                : [
                    'modifier' => 'green',
                    'title' => __('You received an extra discount'),
                    'body' => __('The sales team sent you a discount coupon. Apply it from the coupon card and see the new price.'),
                ];
        }

        return [
            'modifier' => 'green',
            'title' => __('Your quotation is ready'),
            'body' => __('Review the prices and the discount below. If you agree, the parts go to your cart and you can change them before you pay.'),
        ];
    }

    private function isCouponApplied(): bool
    {
        $quote = $this->getQuote();

        return $quote !== null && $quote->getStatus() === Status::READY && $quote->isCouponApplied();
    }

    private function couponSaving(): float
    {
        $quote = $this->getQuote();

        return $quote === null ? 0.0 : $this->math->couponAmount($quote->getGrandTotal(), $quote->getCouponPercent());
    }

    private function linesPerPage(): int
    {
        return $this->config->linesPerPage((int) $this->getQuote()?->getData('store_id'));
    }

    /**
     * @return Item[]
     */
    private function items(): array
    {
        if ($this->items === null) {
            $quote = $this->getQuote();
            $this->items = $quote === null || !$this->isPriced() ? [] : $this->repository->items((int) $quote->getId());
        }

        return $this->items;
    }
}
