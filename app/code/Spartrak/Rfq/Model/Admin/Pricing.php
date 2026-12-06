<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Admin;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Spartrak\Rfq\Model\Config;
use Spartrak\Rfq\Model\File\Storage;
use Spartrak\Rfq\Model\File\UploadValidator;
use Spartrak\Rfq\Model\Notifier;
use Spartrak\Rfq\Model\QuoteMath;
use Spartrak\Rfq\Model\Request;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\ResourceModel\Item as ItemResource;
use Spartrak\Rfq\Model\ResourceModel\Message;
use Spartrak\Rfq\Model\Status;

/**
 * The sales team prices a request (admin B2B › Quotations › a request).
 *
 * The whole list is saved at once, recalculated here (QuoteMath), never
 * trusted from the browser: the net price, the line totals and the three
 * summary figures the customer sees (Figma B3 «ملخص العرض») are derived from
 * the original price, the discount % and the quantity.
 *
 * A line's SKU is matched to the catalogue on save; only a matched, available
 * line can go to the cart when the customer accepts. «مش متوفرة» lines keep
 * their description and quantity and have no price.
 *
 * Saving keeps the request where it is; "send" moves an in-review request to
 * ready, stamps «وصل العرض في» and emails the customer
 * («هيوصلك إيميل أول ما عرض السعر يجهز»). A ready quotation can still be
 * corrected; its customer is not emailed again.
 */
class Pricing
{
    private const TEXT_LIMIT = 2000;

    public function __construct(
        private readonly RequestRepository $repository,
        private readonly ItemResource $itemResource,
        private readonly ProductResource $productResource,
        private readonly QuoteMath $math,
        private readonly Message $messages,
        private readonly Storage $storage,
        private readonly Notifier $notifier,
        private readonly Config $config,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * @param array<int|string, mixed> $lines the posted `lines[n][field]`
     * @throws LocalizedException
     */
    public function save(
        Request $request,
        array $lines,
        string $salesNote,
        bool $freeShipping,
        ?string $quotationField,
        bool $send
    ): void {
        if (!in_array($request->getStatus(), [Status::IN_REVIEW, Status::READY], true)) {
            throw new LocalizedException(__('Only a request in review or a ready quotation can be priced.'));
        }

        $rows = $this->rows($lines);

        if ($send && $request->getStatus() === Status::IN_REVIEW && !$this->hasPricedLine($rows)) {
            throw new LocalizedException(__('Price at least one available part before sending the quotation.'));
        }

        // A quotation with no part linked to a catalogue product could never
        // be accepted: «قبول عرض السعر» would put nothing in the cart.
        if ($send && $request->getStatus() === Status::IN_REVIEW && !$this->hasCartableLine($rows)) {
            throw new LocalizedException(__(
                'None of the priced parts has a SKU that matches a catalogue product, so the customer could not add anything to the cart. Correct the SKUs, then send.'
            ));
        }

        $requestId = (int) $request->getId();

        if ($quotationField !== null) {
            $this->storage->store(
                $requestId,
                UploadValidator::KIND_QUOTATION,
                $quotationField,
                $this->config->maxFileBytes((int) $request->getData('store_id'))
            );
        }

        $this->itemResource->replaceForRequest($requestId, $rows);

        $totals = $this->math->totals(array_map(static fn (array $row): array => [
            'qty' => (float) $row['qty'],
            'original_price' => $row['original_price'] === null ? null : (float) $row['original_price'],
            'unit_price' => $row['unit_price'] === null ? null : (float) $row['unit_price'],
            'is_available' => (bool) $row['is_available'],
        ], $rows));

        $salesNote = $this->clean($salesNote);
        $previousNote = (string) $request->getData('sales_note');

        $request->addData($totals);
        $request->setData('items_count', count($rows));
        $request->setData('free_shipping', $freeShipping ? 1 : 0);
        $request->setData('sales_note', $salesNote !== '' ? $salesNote : null);

        $sending = $send && $request->getStatus() === Status::IN_REVIEW;

        if ($sending) {
            Status::assertMove($request->getStatus(), Status::READY);
            $request->setData('status', Status::READY);
            $request->setData('priced_at', $this->dateTime->gmtDate());
        }

        $this->repository->save($request);

        // The note joins the «الملاحظات» timeline (D3) once, when it changes.
        if ($salesNote !== '' && $salesNote !== $previousNote) {
            $this->messages->add($requestId, 'sales', 'sales_note', $salesNote);
        }

        if ($sending) {
            $this->notifier->ready($request);
        }
    }

    /**
     * @param array<int|string, mixed> $lines
     * @return array<int, array<string, mixed>>
     * @throws LocalizedException
     */
    private function rows(array $lines): array
    {
        $rows = [];
        $position = 0;

        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }

            $name = $this->text($line['name'] ?? '', 255);
            $sku = $this->text($line['sku'] ?? '', 64);
            $partNumber = $this->text($line['part_number'] ?? '', 64);

            // A row the admin added and left empty is not a line.
            if ($name === '' && $sku === '' && $partNumber === '') {
                continue;
            }

            $position++;

            if ($name === '') {
                throw new LocalizedException(__('Line %1 needs a description.', $position));
            }

            $qty = $this->number($line['qty'] ?? '');

            if ($qty === null || $qty <= 0) {
                throw new LocalizedException(__('Line %1 needs a quantity above zero.', $position));
            }

            $available = !empty($line['is_available']);
            $original = $this->number($line['original_price'] ?? '');
            $percent = $this->number($line['discount_percent'] ?? '');

            if ($available && ($original === null || $original <= 0)) {
                throw new LocalizedException(
                    __('Line %1 needs a price, or mark it as not available.', $position)
                );
            }

            if ($percent !== null && ($percent < 0 || $percent >= 100)) {
                throw new LocalizedException(__('Line %1: the discount must be from 0 to 99.99%.', $position));
            }

            $priced = $this->math->line([
                'qty' => $qty,
                'original_price' => $available ? $original : null,
                'discount_percent' => $percent,
                'is_available' => $available,
            ]);

            $productId = $sku !== '' ? (int) $this->productResource->getIdBySku($sku) : 0;

            $rows[] = [
                'product_id' => $productId > 0 ? $productId : null,
                'part_number' => $partNumber !== '' ? $partNumber : null,
                'sku' => $sku !== '' ? $sku : null,
                'name' => $name,
                'qty' => $qty,
                'original_price' => $available ? $original : null,
                'discount_percent' => $available && $percent !== null && $percent > 0 ? $percent : null,
                'unit_price' => $priced['unit_price'],
                'row_total' => $priced['row_total'],
                'is_available' => $available ? 1 : 0,
                'sort_order' => $position,
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function hasCartableLine(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['is_available'] && $row['unit_price'] !== null && $row['product_id'] !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function hasPricedLine(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['is_available'] && $row['unit_price'] !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * A decimal typed by the sales team: English or Arabic-Indic digits, a
     * dot or the Arabic decimal sign, thousands separators ignored.
     */
    private function number(mixed $value): ?float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => '', ',' => '', ' ' => '',
        ]);

        if (!preg_match('/^\d+(\.\d+)?$/', $value)) {
            throw new LocalizedException(__('"%1" is not a number.', $value));
        }

        return round((float) $value, 4);
    }

    private function text(mixed $value, int $limit): string
    {
        return mb_substr(trim(strip_tags((string) $value)), 0, $limit);
    }

    private function clean(string $text): string
    {
        return mb_substr(trim(strip_tags($text)), 0, self::TEXT_LIMIT);
    }
}
