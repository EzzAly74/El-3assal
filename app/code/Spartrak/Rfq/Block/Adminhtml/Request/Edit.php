<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Block\Adminhtml\Request;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\Rfq\Model\Config;
use Spartrak\Rfq\Model\Config\Source\Status as StatusSource;
use Spartrak\Rfq\Model\Item;
use Spartrak\Rfq\Model\Request;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\ResourceModel\File as FileResource;
use Spartrak\Rfq\Model\ResourceModel\Message;
use Spartrak\Rfq\Model\Status;

/**
 * The admin request page (Controller\Adminhtml\Request\Edit). Reads the
 * request, its lines, files and timeline; decides nothing — Model\Admin\*
 * does, behind Save and Answer.
 */
class Edit extends Template
{
    private ?Request $request = null;

    private ?CustomerInterface $customer = null;

    private bool $loaded = false;

    public function __construct(
        Context $context,
        private readonly RequestRepository $repository,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly FileResource $fileResource,
        private readonly Message $messages,
        private readonly Config $config,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly TimezoneInterface $localeDate,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getQuoteRequest(): ?Request
    {
        $this->load();

        return $this->request;
    }

    public function getCustomerName(): string
    {
        $this->load();

        return $this->customer === null
            ? ''
            : trim($this->customer->getFirstname() . ' ' . $this->customer->getLastname());
    }

    public function getCompanyName(): string
    {
        $this->load();

        return $this->customer === null
            ? ''
            : (string) $this->accountReader->value($this->customer, Attributes::COMPANY_NAME);
    }

    public function getCustomerContact(): string
    {
        $this->load();

        if ($this->customer === null) {
            return '';
        }

        $phone = (string) $this->accountReader->value($this->customer, Attributes::BUSINESS_PHONE);
        $email = (string) ($this->accountReader->value($this->customer, Attributes::BUSINESS_EMAIL)
            ?? $this->customer->getEmail());

        return implode(' · ', array_filter([$phone, $email]));
    }

    public function getCustomerUrl(): string
    {
        $request = $this->getQuoteRequest();

        return $request === null ? '' : $this->getUrl('customer/index/edit', ['id' => $request->getCustomerId()]);
    }

    public function getStatusLabel(): string
    {
        $request = $this->getQuoteRequest();

        return $request === null ? '' : (string) StatusSource::label($request->getStatus());
    }

    public function canPrice(): bool
    {
        $request = $this->getQuoteRequest();

        return $request !== null
            && in_array($request->getStatus(), [Status::IN_REVIEW, Status::READY], true)
            && $this->_authorization->isAllowed('Spartrak_Rfq::price');
    }

    public function canSend(): bool
    {
        $request = $this->getQuoteRequest();

        return $this->canPrice() && $request !== null && $request->getStatus() === Status::IN_REVIEW;
    }

    public function canAnswer(): bool
    {
        $request = $this->getQuoteRequest();

        return $request !== null
            && $request->getStatus() === Status::NEGOTIATING
            && $this->_authorization->isAllowed('Spartrak_Rfq::negotiate');
    }

    /**
     * @return Item[]
     */
    public function getLines(): array
    {
        $request = $this->getQuoteRequest();

        return $request === null ? [] : $this->repository->items((int) $request->getId());
    }

    /**
     * @return array<string, array{name: string, size: string, url: string}>
     */
    public function getFiles(): array
    {
        $request = $this->getQuoteRequest();

        if ($request === null) {
            return [];
        }

        $files = [];

        foreach ($this->fileResource->forRequest((int) $request->getId()) as $type => $file) {
            $files[$type] = [
                'name' => (string) $file['original_name'],
                'size' => $this->size((int) $file['file_size']),
                'url' => $this->getUrl('spartrak_rfq/request/download', ['file_id' => (int) $file['file_id']]),
            ];
        }

        return $files;
    }

    /**
     * @return array<int, array{author: string, kind: string, body: string, date: string}>
     */
    public function getTimeline(): array
    {
        $request = $this->getQuoteRequest();

        if ($request === null) {
            return [];
        }

        return array_map(fn (array $row): array => [
            'author' => $row['author'],
            'kind' => $row['kind'],
            'body' => $row['body'],
            'date' => $this->date($row['created_at']),
        ], $this->messages->forRequest((int) $request->getId()));
    }

    public function date(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return $this->localeDate->formatDateTime($value, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT);
    }

    public function money(float $amount): string
    {
        return $this->priceCurrency->format($amount, false);
    }

    /**
     * A number for an input: no trailing zeros, no thousands separator.
     */
    public function plain(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(sprintf('%.4F', (float) $value), '0'), '.');
    }

    public function getDefaultCouponExpiry(): string
    {
        $request = $this->getQuoteRequest();
        $days = $this->config->couponValidityDays($request === null ? null : (int) $request->getData('store_id'));

        return (new \DateTimeImmutable('today'))->modify('+' . $days . ' days')->format('Y-m-d');
    }

    public function getMaxFileMb(): int
    {
        $request = $this->getQuoteRequest();

        return $this->config->maxFileMb($request === null ? null : (int) $request->getData('store_id'));
    }

    public function getSaveUrl(): string
    {
        return $this->getUrl('spartrak_rfq/request/save', ['id' => (int) $this->getRequest()->getParam('id')]);
    }

    /**
     * «Import parts from Excel» (Controller\Adminhtml\Request\Import).
     */
    public function getImportUrl(): string
    {
        return $this->getUrl('spartrak_rfq/request/import', ['id' => (int) $this->getRequest()->getParam('id')]);
    }

    /**
     * Whether the customer's own request file can be imported as it is: only
     * an .xlsx is readable (an .xls has to be re-saved first).
     */
    public function canImportCustomerFile(): bool
    {
        $name = (string) ($this->getFiles()[FileResource::TYPE_REQUEST]['name'] ?? '');

        return $this->canPrice() && str_ends_with(strtolower($name), '.xlsx');
    }

    public function getAnswerUrl(): string
    {
        return $this->getUrl('spartrak_rfq/request/answer', ['id' => (int) $this->getRequest()->getParam('id')]);
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('spartrak_rfq/request/index');
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;

        try {
            $this->request = $this->repository->get((int) $this->getRequest()->getParam('id'));
            $this->customer = $this->customerRepository->getById($this->request->getCustomerId());
        } catch (\Exception) {
            $this->customer = null;
        }
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? sprintf('%.1f MB', $bytes / 1048576)
            : sprintf('%d KB', max(1, (int) round($bytes / 1024)));
    }
}
