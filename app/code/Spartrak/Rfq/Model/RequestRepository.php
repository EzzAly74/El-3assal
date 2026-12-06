<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Spartrak\Rfq\Model\ResourceModel\Item\CollectionFactory as ItemCollectionFactory;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;
use Spartrak\Rfq\Model\ResourceModel\Request\CollectionFactory as RequestCollectionFactory;

/**
 * Loads and saves requests. Every storefront read goes through
 * getForCustomer(), so a request id from the URL is always checked against
 * its owner: somebody else's quote is "not found", never "forbidden" (an
 * answer that would confirm it exists).
 */
class RequestRepository
{
    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly RequestResource $requestResource,
        private readonly RequestCollectionFactory $requestCollectionFactory,
        private readonly ItemCollectionFactory $itemCollectionFactory
    ) {
    }

    /**
     * @throws NoSuchEntityException
     */
    public function get(int $requestId): Request
    {
        $request = $this->requestFactory->create();
        $this->requestResource->load($request, $requestId);

        if (!$request->getId()) {
            throw new NoSuchEntityException(__('This quotation no longer exists.'));
        }

        return $request;
    }

    /**
     * @throws NoSuchEntityException also when the request belongs to someone else
     */
    public function getForCustomer(int $requestId, int $customerId): Request
    {
        $request = $this->get($requestId);

        if ($request->getCustomerId() !== $customerId || $request->getStatus() === Status::CANCELLED) {
            throw new NoSuchEntityException(__('This quotation no longer exists.'));
        }

        return $request;
    }

    public function save(Request $request): Request
    {
        $this->requestResource->save($request);

        return $request;
    }

    public function delete(Request $request): void
    {
        $this->requestResource->delete($request);
    }

    /**
     * One page of a customer's requests, newest first (Figma B1).
     *
     * @return array{items: Request[], total: int}
     */
    public function pageForCustomer(int $customerId, int $page, int $pageSize): array
    {
        $collection = $this->requestCollectionFactory->create();
        $collection->addFieldToFilter('customer_id', $customerId);
        $collection->addFieldToFilter('status', ['neq' => Status::CANCELLED]);
        $collection->setOrder('created_at', $collection::SORT_ORDER_DESC);
        $collection->setOrder('entity_id', $collection::SORT_ORDER_DESC);
        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);

        $total = $collection->getSize();

        // setCurPage() past the end returns the last page silently; asking
        // for page 9 of 2 must show nothing rather than page 2 again.
        if (($page - 1) * $pageSize >= $total) {
            return ['items' => [], 'total' => $total];
        }

        /** @var Request[] $items */
        $items = array_values($collection->getItems());

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return Item[]
     */
    public function items(int $requestId): array
    {
        /** @var Item[] $items */
        $items = array_values($this->itemCollectionFactory->create()->forRequest($requestId)->getItems());

        return $items;
    }

    /**
     * Open requests of a customer, for the business-account cancellation.
     *
     * @return Request[]
     */
    public function openForCustomer(int $customerId): array
    {
        $collection = $this->requestCollectionFactory->create();
        $collection->addFieldToFilter('customer_id', $customerId);
        $collection->addFieldToFilter('status', ['in' => Status::open()]);

        /** @var Request[] $items */
        $items = array_values($collection->getItems());

        return $items;
    }
}
