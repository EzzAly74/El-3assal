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
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\B2b\Exception\ApplicationValidationException;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Config;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\DocumentType;
use Spartrak\B2b\Model\DocumentTypeRepository;
use Spartrak\B2b\Model\Form\Requirement;

/**
 * Everything a SHOPPER can do to their own application before submitting it.
 *
 * The storefront controllers are thin wrappers around this class; every rule
 * lives here, where the admin and any future API reach the same answers.
 *
 *   start()          Step 1 (signed in) — choose or change the account type
 *   saveDetails()    Step 3
 *   uploadDocument() Step 4, one slot
 *   removeDocument() Step 4, one slot
 *   submit()         Step 4 "إرسال الطلب" — draft → pending
 *   resubmit()       My Account "أعد إرسال الطلب" — rejected → pending
 *
 * saveDetails(), uploadDocument() and removeDocument() require an EDITABLE
 * application: a draft, or one the admin sent back for changes (Figma
 * 1598:81094 edits it in place). start() — the account type — stays
 * draft-only: the rejected form does not offer the type (it is locked), and
 * the documents and numbers the admin reviewed belong to that type. Pending
 * and approved applications belong to the review and change only through the
 * hotline.
 */
class Draft
{
    public const STEP_DETAILS = 'details';

    public const STEP_DOCUMENTS = 'documents';

    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly DetailsValidator $detailsValidator,
        private readonly DocumentTypeRepository $documentTypeRepository,
        private readonly Storage $storage,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly DateTime $dateTime,
        private readonly ManagerInterface $eventManager,
        private readonly History $history,
        private readonly ReviewFlags $reviewFlags
    ) {
    }

    /**
     * The attributes that open a draft. Also handed to Registrar by the
     * storefront's guest signup, so a new account is created already in draft
     * in the same save — see Spartrak_CustomerAuth Registrar::register().
     *
     * @return array<string, string>
     *
     * @throws LocalizedException
     */
    public function openingAttributes(string $accountType): array
    {
        if (!AccountType::isB2b($accountType)) {
            throw new LocalizedException(__('Please choose an account type.'));
        }

        return [
            Attributes::ACCOUNT_TYPE => $accountType,
            Attributes::STATUS => ApplicationStatus::DRAFT,
        ];
    }

    /**
     * Step 1 for a signed-in shopper: open a draft, or change the type of the
     * draft they already have.
     *
     * @throws LocalizedException
     */
    public function start(CustomerInterface $customer, string $accountType): CustomerInterface
    {
        $status = $this->accountReader->status($customer);

        if ($this->accountReader->isApplicant($customer) && $status !== ApplicationStatus::DRAFT) {
            throw new LocalizedException(__('You have already submitted a business account application.'));
        }

        foreach ($this->openingAttributes($accountType) as $code => $value) {
            $customer->setCustomAttribute($code, $value);
        }

        return $this->customerRepository->save($customer);
    }

    /**
     * Step 3.
     *
     * @param array<string, mixed> $input
     *
     * @throws ApplicationValidationException
     * @throws LocalizedException
     */
    public function saveDetails(CustomerInterface $customer, array $input): CustomerInterface
    {
        $this->assertEditable($customer);

        $values = $this->detailsValidator->validate(
            (string) $this->accountReader->accountType($customer),
            $input,
            $this->websiteId($customer)
        );

        foreach ($values as $code => $value) {
            $customer->setCustomAttribute($code, $value);
        }

        return $this->customerRepository->save($customer);
    }

    /**
     * Step 4, one slot. `$fileId` is the multipart field name.
     *
     * @throws LocalizedException
     */
    public function uploadDocument(CustomerInterface $customer, string $typeCode, string $fileId): Document
    {
        $this->assertEditable($customer);

        $accountType = (string) $this->accountReader->accountType($customer);

        if (!isset($this->documentTypeRepository->shownFor($accountType)[$typeCode])) {
            throw new LocalizedException(__('This document is not part of your application.'));
        }

        return $this->storage->store(
            (int) $customer->getId(),
            $typeCode,
            $fileId,
            $this->config->documentMaxBytes($this->websiteId($customer))
        );
    }

    /**
     * @throws LocalizedException
     */
    public function removeDocument(CustomerInterface $customer, int $documentId): void
    {
        $this->assertEditable($customer);

        $document = $this->storage->getById($documentId);

        // Someone else's id reads exactly like a missing one: no oracle for
        // which document ids exist.
        if ($document === null || $document->getCustomerId() !== (int) $customer->getId()) {
            throw new LocalizedException(__('The file could not be found.'));
        }

        $this->storage->delete($document);
    }

    /**
     * "إرسال الطلب": draft → pending.
     *
     * Re-checks everything rather than trusting that earlier steps passed:
     * the admin may have tightened a requirement since, and a request can
     * reach this endpoint without the steps before it.
     *
     * @throws ApplicationValidationException field => message; documents are
     *         keyed `document:<code>`, the terms `terms`, details by their
     *         Step 3 field name
     * @throws LocalizedException
     */
    public function submit(CustomerInterface $customer, bool $termsAccepted): CustomerInterface
    {
        $this->assertDraft($customer);

        $websiteId = $this->websiteId($customer);
        $errors = [];

        try {
            $this->detailsValidator->assertStoredComplete($customer, $websiteId);
        } catch (ApplicationValidationException $e) {
            $errors += $e->getErrors();
        }

        $accountType = (string) $this->accountReader->accountType($customer);
        $uploaded = $this->storage->documentsFor((int) $customer->getId());
        $shown = $this->documentTypeRepository->shownFor($accountType);
        $errors += $this->missingDocuments($accountType, $shown, $uploaded);

        if (!$termsAccepted) {
            // Figma 1618:52585: "لازم توافق على الشروط عشان نقدر نراجع طلبك".
            $errors['terms'] = __('You must accept the terms so we can review your request.');
        }

        if ($errors !== []) {
            throw new ApplicationValidationException($errors);
        }

        $this->dropUnaskedDocuments($shown, $uploaded);

        $now = $this->dateTime->gmtDate();
        $customer->setCustomAttribute(Attributes::STATUS, ApplicationStatus::PENDING);
        $customer->setCustomAttribute(Attributes::SUBMITTED_AT, $now);
        $customer->setCustomAttribute(Attributes::TERMS_ACCEPTED_AT, $now);

        $saved = $this->customerRepository->save($customer);

        $this->history->record((int) $saved->getId(), History::SUBMITTED);
        $this->eventManager->dispatch('spartrak_b2b_application_submitted', ['customer' => $saved]);

        return $saved;
    }

    /**
     * "أعد إرسال الطلب" (Figma 1598:81094): the corrected details, posted with
     * the button, plus whatever is in the document slots now → pending again.
     *
     * The details and the documents are checked TOGETHER and every failure is
     * returned at once, so the shopper fixes the whole form in one pass. The
     * terms are not asked again: they were accepted at the first submission
     * and a correction does not change them.
     *
     * The admin's flags are cleared — they were requests for this
     * resubmission — and the "resubmitted" event is what turns the pending
     * page into its "استلمنا التعديلات" variant. The rejection reason stays on
     * the record for the admin who reviews the correction.
     *
     * @param array<string, mixed> $input the details form
     * @throws ApplicationValidationException
     * @throws LocalizedException
     */
    public function resubmit(CustomerInterface $customer, array $input): CustomerInterface
    {
        if (!$this->accountReader->isApplicant($customer)
            || $this->accountReader->status($customer) !== ApplicationStatus::REJECTED
        ) {
            throw new LocalizedException(__('This business account application can no longer be changed here.'));
        }

        $accountType = (string) $this->accountReader->accountType($customer);
        $errors = [];
        $values = [];

        try {
            $values = $this->detailsValidator->validate($accountType, $input, $this->websiteId($customer));
        } catch (ApplicationValidationException $e) {
            $errors += $e->getErrors();
        }

        $uploaded = $this->storage->documentsFor((int) $customer->getId());
        $shown = $this->documentTypeRepository->shownFor($accountType);
        $errors += $this->missingDocuments($accountType, $shown, $uploaded);

        if ($errors !== []) {
            throw new ApplicationValidationException($errors);
        }

        $this->dropUnaskedDocuments($shown, $uploaded);

        foreach ($values as $code => $value) {
            $customer->setCustomAttribute($code, $value);
        }

        $customer->setCustomAttribute(Attributes::STATUS, ApplicationStatus::PENDING);

        $saved = $this->customerRepository->save($customer);
        $customerId = (int) $saved->getId();

        $this->reviewFlags->clear($customerId);
        $this->history->record($customerId, History::RESUBMITTED);
        $this->eventManager->dispatch('spartrak_b2b_application_resubmitted', ['customer' => $saved]);

        return $saved;
    }

    /**
     * Whether the shopper may still change the details and documents: a
     * draft, or an application sent back for changes.
     */
    public function isEditable(CustomerInterface $customer): bool
    {
        return $this->accountReader->isApplicant($customer)
            && in_array(
                $this->accountReader->status($customer),
                [ApplicationStatus::DRAFT, ApplicationStatus::REJECTED],
                true
            );
    }

    /**
     * Where a resumed draft picks up. Derived, never stored: Step 3 until the
     * details pass the current rules, then Step 4.
     */
    public function resumeStep(CustomerInterface $customer): string
    {
        return $this->detailsValidator->isStoredComplete($customer, $this->websiteId($customer))
            ? self::STEP_DOCUMENTS
            : self::STEP_DETAILS;
    }

    /**
     * @throws LocalizedException
     */
    private function assertDraft(CustomerInterface $customer): void
    {
        if (!$this->accountReader->isDraft($customer)) {
            throw new LocalizedException(__('This business account application can no longer be changed here.'));
        }
    }

    /**
     * @throws LocalizedException
     */
    private function assertEditable(CustomerInterface $customer): void
    {
        if (!$this->isEditable($customer)) {
            throw new LocalizedException(__('This business account application can no longer be changed here.'));
        }
    }

    /**
     * Required documents this account type is asked for and has no file in.
     *
     * @param array<string, DocumentType> $shown
     * @param array<string, Document> $uploaded
     * @return array<string, Phrase>
     */
    private function missingDocuments(string $accountType, array $shown, array $uploaded): array
    {
        $errors = [];

        foreach ($shown as $code => $type) {
            if ($type->requirementFor($accountType) === Requirement::REQUIRED && !isset($uploaded[$code])) {
                $errors['document:' . $code] = __('Please upload this document.');
            }
        }

        return $errors;
    }

    /**
     * Files for slots this account type is no longer asked for (the shopper
     * switched type, or the admin retired a document) are not part of what is
     * being submitted. Dropping them means the admin reviews exactly the
     * application the shopper saw.
     *
     * @param array<string, DocumentType> $shown
     * @param array<string, Document> $uploaded
     */
    private function dropUnaskedDocuments(array $shown, array $uploaded): void
    {
        foreach ($uploaded as $code => $document) {
            if (!isset($shown[$code])) {
                $this->storage->delete($document);
            }
        }
    }

    private function websiteId(CustomerInterface $customer): int
    {
        $websiteId = $customer->getWebsiteId();

        if ($websiteId !== null && (int) $websiteId > 0) {
            return (int) $websiteId;
        }

        return (int) $this->storeManager->getWebsite()->getId();
    }
}
