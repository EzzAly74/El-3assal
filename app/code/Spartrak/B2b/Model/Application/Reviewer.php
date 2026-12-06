<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * Approving, sending back and rejecting a B2B application — the only two writes that change
 * what a business customer pays.
 *
 * The group is NOT set here. Observer\DeriveCustomerGroup does it on save,
 * from the status this class writes, so there is exactly one place in the
 * project that decides which group a customer belongs to. A reviewer that also
 * set the group would be a second implementation of the same rule, free to
 * disagree with the first the moment tiers arrive.
 *
 * Both methods return whether anything actually changed, so a mass action can
 * report "4 approved, 2 already approved" instead of claiming work it did not
 * do.
 */
class Reviewer
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly Notifier $notifier,
        private readonly ManagerInterface $eventManager,
        private readonly DateTime $dateTime,
        private readonly History $history,
        private readonly ReviewFlags $reviewFlags
    ) {
    }

    /**
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function approve(int $customerId, ?int $adminUserId): bool
    {
        $customer = $this->loadApplicant($customerId);

        if ($this->accountReader->status($customer) === ApplicationStatus::APPROVED) {
            return false;
        }

        $this->stamp($customer, ApplicationStatus::APPROVED, $adminUserId);
        // A previous refusal is history once the account is approved; leaving
        // the reason behind would show "rejected because…" on an active
        // business account.
        $customer->setCustomAttribute(Attributes::REJECTION_REASON, '');

        $saved = $this->customerRepository->save($customer);

        // Requests for changes are answered once the account is approved.
        $this->reviewFlags->clear($customerId);
        $this->history->record($customerId, History::APPROVED);

        $this->eventManager->dispatch(
            'spartrak_b2b_application_approved',
            ['customer' => $saved, 'admin_user_id' => $adminUserId]
        );

        $this->notifier->approved($saved);

        return true;
    }

    /**
     * "Request changes": the application goes back to the applicant, who
     * edits it in place on My Account › حساب الأعمال (Figma 1598:81094).
     *
     * The admin's notes ARE the request (client, 2026-12-03: no separate
     * reason box): each attaches a message to one field (keyed by the Step 3
     * field name) or one document (keyed by its type code), replaces whatever
     * the previous request flagged, and is listed in the email. At least one
     * note is required — otherwise the applicant is told to change something
     * without being told what. `$reason` is optional extra text (the customer
     * page's "Revoke" prompt still sends one).
     *
     * @param array<string, string> $fieldNotes
     * @param array<string, string> $documentNotes
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function reject(
        int $customerId,
        string $reason,
        ?int $adminUserId,
        array $fieldNotes = [],
        array $documentNotes = []
    ): bool {
        $reason = trim($reason);
        $notes = array_values(array_filter(
            array_map('trim', array_merge(array_values($fieldNotes), array_values($documentNotes))),
            static fn (string $note): bool => $note !== ''
        ));

        if ($reason === '' && $notes === []) {
            throw new LocalizedException(
                __('Write a note on at least one field or document so the applicant knows what to change.')
            );
        }

        $customer = $this->loadApplicant($customerId);

        if ($this->accountReader->status($customer) === ApplicationStatus::REJECTED) {
            return false;
        }

        $this->stamp($customer, ApplicationStatus::REJECTED, $adminUserId);
        $customer->setCustomAttribute(Attributes::REJECTION_REASON, $reason);

        $saved = $this->customerRepository->save($customer);

        $this->reviewFlags->replace($customerId, $fieldNotes, $documentNotes);
        $this->history->record($customerId, History::CHANGES_REQUESTED);

        $this->eventManager->dispatch(
            'spartrak_b2b_application_rejected',
            ['customer' => $saved, 'admin_user_id' => $adminUserId, 'reason' => $reason]
        );

        $this->notifier->changesRequested(
            $saved,
            implode("\n", array_map(static fn (string $line): string => '• ' . $line, array_merge(
                $reason !== '' ? [$reason] : [],
                $notes
            )))
        );

        return true;
    }

    /**
     * "Reject": the application is refused for good. The reason is required,
     * kept on the record and emailed — it is the only thing the applicant is
     * told. The customer keeps their account at retail prices; the
     * application can no longer be edited (Draft::isEditable()).
     *
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function decline(int $customerId, string $reason, ?int $adminUserId): bool
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new LocalizedException(__('Enter the reason for rejecting this application.'));
        }

        $customer = $this->loadApplicant($customerId);

        if ($this->accountReader->status($customer) === ApplicationStatus::DECLINED) {
            return false;
        }

        $this->stamp($customer, ApplicationStatus::DECLINED, $adminUserId);
        $customer->setCustomAttribute(Attributes::REJECTION_REASON, $reason);

        $saved = $this->customerRepository->save($customer);

        // Notes from an earlier "request changes" no longer apply.
        $this->reviewFlags->clear($customerId);
        $this->history->record($customerId, History::DECLINED);

        $this->eventManager->dispatch(
            'spartrak_b2b_application_declined',
            ['customer' => $saved, 'admin_user_id' => $adminUserId, 'reason' => $reason]
        );

        $this->notifier->rejected($saved, $reason);

        return true;
    }

    /**
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    private function loadApplicant(int $customerId): CustomerInterface
    {
        $customer = $this->customerRepository->getById($customerId);

        if (!$this->accountReader->isApplicant($customer)) {
            throw new LocalizedException(
                __('Customer %1 has not applied for a business account.', $customerId)
            );
        }

        // A draft is an unfinished form: approving it would grant business
        // prices to an account whose required documents may not exist.
        if (!$this->accountReader->isSubmitted($customer)) {
            throw new LocalizedException(
                __('Customer %1 has not submitted their business application yet.', $customerId)
            );
        }

        return $customer;
    }

    private function stamp(CustomerInterface $customer, string $status, ?int $adminUserId): void
    {
        $customer->setCustomAttribute(Attributes::STATUS, $status);
        // gmtDate, not the admin's timezone: the column is read back through
        // Magento's own timezone conversion, which assumes UTC in the database.
        $customer->setCustomAttribute(Attributes::REVIEWED_AT, $this->dateTime->gmtDate());
        $customer->setCustomAttribute(Attributes::REVIEWED_BY, (string) ($adminUserId ?? 0));
    }
}
