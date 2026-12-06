<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Block\Adminhtml\Application;

use Magento\Backend\Block\Template\Context;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Spartrak\B2b\Block\Adminhtml\Customer\Documents;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Application\History;
use Spartrak\B2b\Model\Application\ReviewFlags;
use Spartrak\B2b\Model\Application\Summary;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Spartrak\B2b\Model\ResourceModel\DocumentType\CollectionFactory as DocumentTypeCollectionFactory;

/**
 * The review page (Controller\Adminhtml\Application\Review).
 *
 * Extends the customer page's Documents block for its labels, sizes and
 * ACL-checked download links, so the two admin screens list a document the
 * same way. Everything else is read from the domain: Summary for the rows the
 * applicant also sees, ReviewFlags and the stored reason for what the last
 * rejection asked, History for the timeline.
 */
class Review extends Documents
{
    private ?CustomerInterface $customer = null;

    private bool $loaded = false;

    public function __construct(
        Context $context,
        Storage $storage,
        DocumentTypeCollectionFactory $documentTypeCollectionFactory,
        BilingualLabel $bilingualLabel,
        private readonly TimezoneInterface $localeDate,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly Summary $summary,
        private readonly ReviewFlags $reviewFlags,
        private readonly History $history,
        array $data = []
    ) {
        parent::__construct($context, $storage, $documentTypeCollectionFactory, $bilingualLabel, $localeDate, $data);
    }

    public function getCustomer(): ?CustomerInterface
    {
        if (!$this->loaded) {
            $this->loaded = true;

            try {
                $this->customer = $this->customerRepository->getById((int) $this->getRequest()->getParam('id'));
            } catch (\Exception) {
                $this->customer = null;
            }
        }

        return $this->customer;
    }

    public function getCustomerName(): string
    {
        $customer = $this->getCustomer();

        return $customer === null ? '' : trim($customer->getFirstname() . ' ' . $customer->getLastname());
    }

    public function getAccountTypeLabel(): string
    {
        $type = $this->getCustomer() === null ? null : $this->accountReader->accountType($this->getCustomer());

        return $type === null ? '' : (string) AccountType::label($type);
    }

    public function getStatus(): string
    {
        $customer = $this->getCustomer();

        return $customer === null ? '' : (string) $this->accountReader->status($customer);
    }

    public function getStatusLabel(): string
    {
        return (string) ApplicationStatus::label($this->getStatus());
    }

    /**
     * Only a pending application is decided here. An approved one is revoked
     * from the customer page (its own prompt); a rejected one is waiting for
     * the applicant.
     */
    public function canDecide(): bool
    {
        return $this->getStatus() === ApplicationStatus::PENDING
            && $this->_authorization->isAllowed('Spartrak_B2b::review');
    }

    /**
     * @return array<int, array{field: string, label: string, value: string}>
     */
    public function getRows(): array
    {
        $customer = $this->getCustomer();

        return $customer === null ? [] : $this->summary->rows($customer);
    }

    /**
     * What the last rejection asked, for the "previous request" column.
     *
     * @return array{fields: array<string, string>, documents: array<string, array{message: string, created_at: string}>}
     */
    public function getFlags(): array
    {
        $customer = $this->getCustomer();

        return $customer === null
            ? ['fields' => [], 'documents' => []]
            : $this->reviewFlags->forCustomer((int) $customer->getId());
    }

    public function getRejectionReason(): string
    {
        $customer = $this->getCustomer();

        return $customer === null ? '' : (string) $this->accountReader->value($customer, Attributes::REJECTION_REASON);
    }

    /**
     * @return array<int, array{label: string, date: string}>
     */
    public function getTimeline(): array
    {
        $customer = $this->getCustomer();

        if ($customer === null) {
            return [];
        }

        $timeline = [];

        foreach ($this->history->forCustomer((int) $customer->getId()) as $event) {
            $timeline[] = [
                'label' => (string) match ($event['event']) {
                    History::SUBMITTED => __('Submitted'),
                    History::CHANGES_REQUESTED => __('Changes requested'),
                    History::RESUBMITTED => __('Resubmitted with changes'),
                    History::APPROVED => __('Approved'),
                    History::DECLINED => __('Rejected'),
                    default => $event['event'],
                },
                'date' => $this->localeDate->formatDateTime(
                    $event['created_at'],
                    \IntlDateFormatter::MEDIUM,
                    \IntlDateFormatter::SHORT
                ),
            ];
        }

        return $timeline;
    }

    public function getApproveUrl(): string
    {
        return $this->getUrl('spartrak_b2b/application/approve');
    }

    public function getRejectUrl(): string
    {
        return $this->getUrl('spartrak_b2b/application/reject');
    }

    /**
     * "Reject" (refuse for good): a pending application, or one waiting for
     * the applicant's changes.
     */
    public function canDecline(): bool
    {
        return in_array($this->getStatus(), [ApplicationStatus::PENDING, ApplicationStatus::REJECTED], true)
            && $this->_authorization->isAllowed('Spartrak_B2b::review');
    }

    public function getDeclineUrl(): string
    {
        return $this->getUrl('spartrak_b2b/application/decline');
    }

    public function getCustomerEditUrl(): string
    {
        return $this->getUrl('customer/index/edit', ['id' => (int) $this->getRequest()->getParam('id')]);
    }

    public function getCustomerId(): int
    {
        return (int) $this->getRequest()->getParam('id');
    }
}
