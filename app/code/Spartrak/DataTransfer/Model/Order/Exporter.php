<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Order;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\ResourceModel\Order\Address\CollectionFactory as AddressCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Item\CollectionFactory as ItemCollectionFactory;
use Spartrak\DataTransfer\Model\AdminLanguage;
use Spartrak\DataTransfer\Model\ExportFile;
use Spartrak\DataTransfer\Model\Product\ColumnSet;
use Spartrak\DataTransfer\Model\Xlsx\WriterFactory;

/**
 * The order grid's Excel export, in detail: ONE ROW PER ORDERED ITEM.
 *
 * The native "Excel XML" export writes the grid's own columns, one row per
 * order — it cannot say what was bought. Here every item gets a row carrying
 * its order's details beside it, so the sheet answers both "what did this
 * customer order" and "how many of this part went out this month" with a
 * filter or a pivot table:
 *
 *   order       number, date (admin timezone), status, store view
 *   customer    name, phone, email
 *   fulfilment  delivery / branch / depot / customer-added depot, the
 *               location's name and details, governorate, city, street,
 *               shipping method and amount
 *   payment     method, subtotal, discount, grand total, currency, the
 *               customer's order note
 *   item        SKU, product name, brand, quantity, unit price, discount,
 *               row total
 *
 * Arabic: product names, customer names and addresses are written as typed
 * (UTF-8); the sheet opens right-to-left and with Arabic headers for an admin
 * working in Arabic.
 *
 * 200 orders per batch, with that batch's items, addresses and brands each
 * loaded in ONE query — four queries per 200 orders, not two per order.
 */
class Exporter
{
    private const BATCH = 200;

    public function __construct(
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly ItemCollectionFactory $itemCollectionFactory,
        private readonly AddressCollectionFactory $addressCollectionFactory,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly TimezoneInterface $timezone,
        private readonly AdminLanguage $language,
        private readonly ColumnSet $columnSet,
        private readonly WriterFactory $writerFactory,
        private readonly ExportFile $exportFile
    ) {
    }

    /**
     * @param int[] $orderIds
     * @return string the file name, relative to ExportFile's directory
     */
    public function export(array $orderIds): string
    {
        $fileName = 'orders_' . date('Ymd_His') . '.xlsx';
        $writer = $this->writerFactory->create();
        $writer->open($this->exportFile->absolutePath($fileName), (string) __('Orders'), $this->language->isArabic());
        $writer->writeRow($this->headers(), true);

        $ids = array_values(array_unique(array_map('intval', $orderIds)));
        rsort($ids);

        foreach (array_chunk($ids, self::BATCH) as $batch) {
            $orders = $this->orderCollectionFactory->create()
                ->addFieldToFilter('entity_id', ['in' => $batch])
                ->setOrder('entity_id', 'DESC');

            $items = $this->items($batch);
            $addresses = $this->addresses($batch);
            $brands = $this->brands($items);

            /** @var Order $order */
            foreach ($orders as $order) {
                $orderId = (int) $order->getId();
                $shipping = $order->getIsVirtual() ? null : ($addresses[$orderId]['shipping'] ?? null);
                $contact = $shipping ?? ($addresses[$orderId]['billing'] ?? null);

                foreach ($items[$orderId] ?? [] as $item) {
                    $writer->writeRow($this->row($order, $item, $shipping, $contact, $brands));
                }
            }

            $orders->clear();
        }

        $writer->close();

        return $fileName;
    }

    /**
     * @return string[]
     */
    private function headers(): array
    {
        return array_map('strval', [
            __('Order #'), __('Order date'), __('Status'), __('Store view'),
            __('Customer name'), __('Customer phone'), __('Customer email'),
            __('Fulfilment'), __('Pickup location'), __('Pickup location details'),
            __('Governorate'), __('City'), __('Street'),
            __('Shipping method'), __('Shipping amount'),
            __('Payment method'), __('Subtotal'), __('Discount'), __('Grand total'), __('Currency'),
            __('Customer note'),
            __('SKU'), __('Product name'), __('Brand'), __('Quantity ordered'), __('Unit price'),
            __('Item discount'), __('Row total'),
        ]);
    }

    /**
     * @param array<int, string> $brands product id => brand label
     * @return array<int, string|int|float|null>
     */
    private function row(Order $order, Item $item, ?Address $shipping, ?Address $contact, array $brands): array
    {
        return [
            (string) $order->getIncrementId(),
            $this->localDate((string) $order->getCreatedAt()),
            (string) $order->getStatusLabel(),
            (string) $order->getStore()->getName(),
            trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname())
                ?: ($contact ? trim($contact->getFirstname() . ' ' . $contact->getLastname()) : ''),
            // Text, not a number: a phone's leading zero is part of it.
            $contact ? (string) $contact->getTelephone() : '',
            (string) $order->getCustomerEmail(),
            $this->fulfilment($shipping),
            $shipping ? (string) $shipping->getData('spartrak_pickup_name') : '',
            $shipping ? (string) $shipping->getData('spartrak_pickup_address') : '',
            $shipping ? (string) $shipping->getRegion() : '',
            $shipping ? (string) $shipping->getCity() : '',
            $shipping ? implode(', ', array_filter((array) $shipping->getStreet())) : '',
            (string) $order->getShippingDescription(),
            (float) $order->getShippingAmount(),
            $this->paymentTitle($order),
            (float) $order->getSubtotal(),
            (float) $order->getDiscountAmount(),
            (float) $order->getGrandTotal(),
            (string) $order->getOrderCurrencyCode(),
            (string) $order->getCustomerNote(),
            (string) $item->getSku(),
            (string) $item->getName(),
            $brands[(int) $item->getProductId()] ?? '',
            (float) $item->getQtyOrdered(),
            (float) $item->getPrice(),
            (float) $item->getDiscountAmount(),
            (float) $item->getRowTotal(),
        ];
    }

    private function fulfilment(?Address $shipping): string
    {
        $type = $shipping ? (string) $shipping->getData('spartrak_pickup_type') : '';

        return match (true) {
            $type === 'depot' && (int) $shipping->getData('spartrak_pickup_custom') === 1
                => (string) __('Collect from depot (customer-added depot)'),
            $type === 'depot' => (string) __('Collect from depot'),
            $type === 'branch' => (string) __('Collect from branch'),
            default => (string) __('Delivery'),
        };
    }

    private function paymentTitle(Order $order): string
    {
        $payment = $order->getPayment();

        if ($payment === null) {
            return '';
        }

        // The title as it was when the order was placed (core records it).
        $information = (array) $payment->getAdditionalInformation();
        $title = (string) ($information['method_title'] ?? '');

        return $title !== '' ? $title : (string) $payment->getMethod();
    }

    private function localDate(string $utc): string
    {
        if ($utc === '') {
            return '';
        }

        return $this->timezone->date(new \DateTime($utc, new \DateTimeZone('UTC')))->format('Y-m-d H:i');
    }

    /**
     * The batch's VISIBLE items (a configurable's child row is not a second
     * purchase), grouped by order, in one query.
     *
     * @param int[] $orderIds
     * @return array<int, Item[]>
     */
    private function items(array $orderIds): array
    {
        $collection = $this->itemCollectionFactory->create()
            ->addFieldToFilter('order_id', ['in' => $orderIds])
            ->addFieldToFilter('parent_item_id', ['null' => true])
            ->setOrder('item_id', 'ASC');

        $grouped = [];

        foreach ($collection as $item) {
            $grouped[(int) $item->getOrderId()][] = $item;
        }

        return $grouped;
    }

    /**
     * @param int[] $orderIds
     * @return array<int, array<string, Address>> order id => address type => address
     */
    private function addresses(array $orderIds): array
    {
        $collection = $this->addressCollectionFactory->create()
            ->addFieldToFilter('parent_id', ['in' => $orderIds]);

        $grouped = [];

        foreach ($collection as $address) {
            $grouped[(int) $address->getParentId()][(string) $address->getAddressType()] = $address;
        }

        return $grouped;
    }

    /**
     * The brand of every product in this batch, in one collection load. Empty
     * when the catalogue has no `brand` attribute.
     *
     * @param array<int, Item[]> $items
     * @return array<int, string>
     */
    private function brands(array $items): array
    {
        $attribute = $this->columnSet->attribute('brand');

        if ($attribute === null) {
            return [];
        }

        $productIds = [];

        foreach ($items as $orderItems) {
            foreach ($orderItems as $item) {
                $productIds[] = (int) $item->getProductId();
            }
        }

        $productIds = array_values(array_unique(array_filter($productIds)));

        if ($productIds === []) {
            return [];
        }

        $brands = [];
        $products = $this->productCollectionFactory->create()
            ->addIdFilter($productIds)
            ->addAttributeToSelect('brand');

        foreach ($products as $product) {
            $label = $product->getAttributeText('brand');
            $brands[(int) $product->getId()] = is_array($label) ? implode(', ', $label) : (string) $label;
        }

        return $brands;
    }
}
