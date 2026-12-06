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
use Spartrak\Rfq\Model\Access;
use Spartrak\Rfq\Model\Config;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\Status;
use Spartrak\Rfq\Model\Storefront\Format;
use Spartrak\Rfq\Model\Storefront\Pager;

/**
 * «عروض الأسعار» (Figma B1 / B1·e): the customer's requests, newest first, a
 * page at a time («عرض 1–4 من 16 طلب»).
 */
class QuoteList implements ArgumentInterface
{
    /** @var array{items: array<int, array<string, mixed>>, pager: array{page: int, pages: int, from: int, to: int, total: int}}|null */
    private ?array $page = null;

    public function __construct(
        private readonly Access $access,
        private readonly RequestRepository $repository,
        private readonly Config $config,
        private readonly Format $format,
        private readonly RequestInterface $request,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @return array<int, array{number: string, url: string, pill: array{label: Phrase, modifier: string}, amount: string, line: string}>
     */
    public function getItems(): array
    {
        return $this->load()['items'];
    }

    /**
     * @return array{page: int, pages: int, from: int, to: int, total: int}
     */
    public function getPager(): array
    {
        return $this->load()['pager'];
    }

    /**
     * @return int[]
     */
    public function getPageNumbers(): array
    {
        $pager = $this->getPager();

        return Pager::numbers($pager['page'], $pager['pages']);
    }

    public function getPageUrl(int $page): string
    {
        return $this->url->getUrl('rfq/quote', ['_secure' => true, '_query' => $page > 1 ? ['p' => $page] : []]);
    }

    /**
     * @return array<int, string> page number => URL, every page
     */
    public function getPageUrls(): array
    {
        $urls = [];
        $pages = $this->getPager()['pages'];

        for ($page = 1; $page <= $pages; $page++) {
            $urls[$page] = $this->getPageUrl($page);
        }

        return $urls;
    }

    public function getCreateUrl(): string
    {
        return $this->url->getUrl('rfq/request/create', ['_secure' => true]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, pager: array{page: int, pages: int, from: int, to: int, total: int}}
     */
    private function load(): array
    {
        if ($this->page !== null) {
            return $this->page;
        }

        $customer = $this->access->businessCustomer();

        if ($customer === null) {
            return $this->page = ['items' => [], 'pager' => Pager::state(1, 1, 0)];
        }

        $pageSize = $this->config->quotesPerPage((int) $customer->getStoreId());
        $page = max(1, (int) $this->request->getParam('p', 1));
        $result = $this->repository->pageForCustomer((int) $customer->getId(), $page, $pageSize);

        $items = [];

        foreach ($result['items'] as $request) {
            $status = $request->getStatus();

            $items[] = [
                'number' => $request->getIncrementId(),
                'url' => $this->url->getUrl('rfq/quote/view', ['id' => (int) $request->getId(), '_secure' => true]),
                'pill' => Pill::for($status),
                'amount' => $status === Status::IN_REVIEW ? '' : $this->format->money($request->getGrandTotal()),
                'line' => (string) match ($status) {
                    Status::IN_REVIEW => __('We will send you the quotation as soon as it is ready'),
                    Status::ACCEPTED => __('Accepted on %1', $this->format->date($request->getData('accepted_at'))),
                    Status::DECLINED => __('Declined on %1', $this->format->date($request->getData('declined_at'))),
                    default => __('Quotation received on %1', $this->format->date($request->getData('priced_at'))),
                },
            ];
        }

        return $this->page = [
            'items' => $items,
            'pager' => Pager::state($page, $pageSize, $result['total']),
        ];
    }
}
