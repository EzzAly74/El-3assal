<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Attribute as OrderAttributeSaver;

/**
 * The optional document image on an order's delivery / pickup method.
 *
 * Client request at handoff: the admin may attach an image — usually the
 * shipment's بوليصة التأمين — and the customer sees it next to the method on
 * their order page. Always optional; no image means the page is as it was.
 *
 * ===========================================================================
 * WHICH ORDERS IT APPLIES TO — isApplicable()
 * ===========================================================================
 * Business rule: a policy is only needed when the parcel travels without a
 * named driver the customer can call.
 *
 *   شحن (courier delivery)                          applies
 *   استلام من الموقف, operator WITHOUT a driver     applies
 *   استلام من الموقف, operator WITH a driver        no — the driver card covers it
 *   استلام من الفرع                                  no — collected over the counter
 *
 * "With a driver" is the operator's `Parcels travel with a driver` flag, read
 * through ConsignmentPolicy — the one authority the driver card, the dispatch
 * gate and the tracking rail already share, so this cannot disagree with them.
 *
 * Applicability is checked on every surface — the admin panel, the save
 * controller, the customer row and both streaming responses — so a document
 * left on an order whose method later changed is not shown either.
 *
 * ===========================================================================
 * ONE COLUMN WRITE, NOT AN ORDER SAVE
 * ===========================================================================
 * The value lives on sales_order (etc/db_schema.xml). It is written with core's
 * Sales\Model\ResourceModel\Attribute::saveAttribute() — the same call core
 * uses for `email_sent` — so attaching a picture updates one column and does
 * not run the order through a full save, its totals, its grid reindex and the
 * dispatch gate observers for a change that touches none of them.
 *
 * Each change is written to the order history (not visible to the customer),
 * because it is the only record of who attached or removed what.
 */
class MethodDocument
{
    public const FIELD = 'spartrak_method_document';

    public function __construct(
        private readonly MethodDocumentStorage $storage,
        private readonly OrderAttributeSaver $attributeSaver,
        private readonly OrderStatusHistoryRepositoryInterface $historyRepository,
        private readonly FulfilmentChannel $channel,
        private readonly ConsignmentPolicy $consignmentPolicy
    ) {
    }

    /**
     * Does this order's method take a document at all? See the class header.
     */
    public function isApplicable(OrderInterface $order): bool
    {
        return !$this->channel->isPickup($order) || $this->consignmentPolicy->isSelfCollectDepot($order);
    }

    /**
     * The stored path, or null when the admin attached nothing.
     */
    public function getPath(OrderInterface $order): ?string
    {
        $path = trim((string) ($order instanceof Order ? $order->getData(self::FIELD) : ''));

        return $path === '' ? null : $path;
    }

    /**
     * Is there a document to SHOW? Applicability included, so every reader —
     * admin panel, customer row, streaming responses — gets the rule for free.
     */
    public function has(OrderInterface $order): bool
    {
        return $this->getPath($order) !== null && $this->isApplicable($order);
    }

    /**
     * A short token that changes whenever the document is replaced, for
     * cache-busting the streaming URL. The response is `private`, so this only
     * ever affects the viewer's own browser cache.
     */
    public function getVersion(OrderInterface $order): string
    {
        return substr(hash('sha256', (string) $this->getPath($order)), 0, 8);
    }

    /**
     * The name the file is presented under — `order-000000123-document.jpg` —
     * never the admin's original upload name.
     */
    public function getFileName(OrderInterface $order): string
    {
        return sprintf('order-%s-document.%s', $order->getIncrementId(), $this->getExtension($order));
    }

    /**
     * `jpg`, `png` or `webp` — from the stored name, which MethodDocumentStorage
     * derived from the file's own bytes.
     */
    public function getExtension(OrderInterface $order): string
    {
        return preg_match('/\.([a-z]+)$/', (string) $this->getPath($order), $match) === 1
            ? $match[1]
            : 'jpg';
    }

    /**
     * Attach (or replace) the document.
     *
     * @param array{name?: string, type?: string, tmp_name?: string, size?: int, error?: int} $file
     * @throws LocalizedException
     */
    public function attach(Order $order, array $file): void
    {
        // Enforced here, not only by hiding the panel: a hidden form is not a
        // rule, and this is the one door every upload passes through.
        if (!$this->isApplicable($order)) {
            throw new LocalizedException(__(
                'A delivery document applies only to shipped orders and to station collections '
                . 'without a driver.'
            ));
        }

        $previous = $this->getPath($order);
        $relative = $this->storage->store($file);

        try {
            $this->write($order, $relative);
        } catch (\Exception $e) {
            // The column was not repointed, so the new file belongs to nothing.
            $this->storage->deleteQuietly($relative);

            throw $e;
        }

        // Only after the order points at the new file, so a failed write never
        // leaves the order with a path to a deleted image.
        if ($previous !== null) {
            $this->storage->deleteQuietly($previous);
        }

        $this->recordHistory(
            $order,
            $previous === null
                ? __('Delivery document attached. The customer can see it on their order page.')
                : __('Delivery document replaced. The customer can see it on their order page.')
        );
    }

    /**
     * @throws LocalizedException
     */
    public function remove(Order $order): void
    {
        $previous = $this->getPath($order);

        if ($previous === null) {
            return;
        }

        $this->write($order, null);
        $this->storage->deleteQuietly($previous);
        $this->recordHistory($order, __('Delivery document removed.'));
    }

    private function write(Order $order, ?string $relative): void
    {
        $order->setData(self::FIELD, $relative);
        $this->attributeSaver->saveAttribute($order, self::FIELD);
    }

    private function recordHistory(Order $order, Phrase $comment): void
    {
        $history = $order->addCommentToStatusHistory((string) $comment, false, false);
        $history->setIsCustomerNotified(0);
        $this->historyRepository->save($history);
    }
}
