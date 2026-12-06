<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\ViewModel;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\DocumentTypeRepository;

/**
 * The "استلمنا طلبك" summary box (Figma 1618:51998): account type, business
 * name, the documents sent and the status pill — all read from the record.
 *
 * Shared by the controller (is there anything to show?) and the template, so
 * the customer is loaded once per request.
 */
class Received implements ArgumentInterface
{
    private ?CustomerInterface $customer = null;

    private bool $loaded = false;

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly Storage $storage,
        private readonly DocumentTypeRepository $documentTypeRepository
    ) {
    }

    public function isPending(): bool
    {
        $customer = $this->customer();

        return $customer !== null && $this->accountReader->status($customer) === ApplicationStatus::PENDING;
    }

    public function getAccountTypeLabel(): string
    {
        $customer = $this->customer();
        $type = $customer !== null ? $this->accountReader->accountType($customer) : null;

        return $type !== null ? (string) AccountType::label($type) : '';
    }

    public function getBusinessName(): string
    {
        $customer = $this->customer();

        return $customer !== null ? (string) $this->accountReader->value($customer, Attributes::COMPANY_NAME) : '';
    }

    /**
     * "سجل تجاري + بطاقة ضريبية" — the labels of the documents sent, in the
     * admin's order, joined the way Figma joins them.
     */
    public function getDocumentsSummary(): string
    {
        $customer = $this->customer();

        if ($customer === null) {
            return '';
        }

        $uploaded = $this->storage->documentsFor((int) $customer->getId());
        $labels = [];

        foreach ($this->documentTypeRepository->shownFor((string) $this->accountReader->accountType($customer)) as $code => $type) {
            if (isset($uploaded[$code])) {
                $labels[] = $this->documentTypeRepository->label($type);
            }
        }

        return implode(' + ', $labels);
    }

    private function customer(): ?CustomerInterface
    {
        if ($this->loaded) {
            return $this->customer;
        }

        $this->loaded = true;

        if (!$this->customerSession->isLoggedIn()) {
            return null;
        }

        try {
            $this->customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());
        } catch (\Exception) {
            $this->customer = null;
        }

        return $this->customer;
    }
}
