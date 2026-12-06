<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\ViewModel;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Application\DetailsValidator;
use Spartrak\B2b\Model\Application\History;
use Spartrak\B2b\Model\Application\ReviewFlags;
use Spartrak\B2b\Model\Application\Summary;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Config;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\Document\UploadValidator;
use Spartrak\B2b\Model\DocumentTypeRepository;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2bStorefront\Model\ApplicationState;
use Spartrak\B2bStorefront\Model\DocumentPresenter;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * Everything My Account › "حساب الأعمال" prints, for the signed-in customer
 * (Figma 1597:78295 desktop, 1650:62406 mobile; readings in
 * .claude/b2b-figma/02-account-and-prices.md).
 *
 * The page has one state at a time, from getState():
 *
 *   none           never applied (or cancelled)   empty state, join button
 *   draft          started, not submitted         empty state, "كمّل الطلب"
 *   pending        submitted, waiting              band + details + documents
 *   pending_again  resubmitted after changes       same, "استلمنا التعديلات"
 *   rejected       sent back for changes           band + reasons + edit form
 *   declined       refused for good                band + reason, read only
 *   approved       active                          band + details + cancel
 *
 * Every rule comes from Spartrak_B2b (statuses, requirements, flags, history);
 * this class only reads them and shapes them for one template.
 *
 * DIGITS: dates are formatted with `@numbers=latn` — English digits with the
 * locale's month names ("24 نوفمبر 2026"), the client's rule for every number
 * on the storefront (2026-12-02).
 */
class BusinessAccount implements ArgumentInterface
{
    public const STATE_NONE = 'none';

    public const STATE_DRAFT = 'draft';

    public const STATE_PENDING = 'pending';

    public const STATE_PENDING_AGAIN = 'pending_again';

    public const STATE_REJECTED = 'rejected';

    /** Refused for good by the admin ("Reject"), with a reason. */
    public const STATE_DECLINED = 'declined';

    public const STATE_APPROVED = 'approved';

    private ?CustomerInterface $customer = null;

    private bool $customerLoaded = false;

    /** @var array<int, array{event: string, created_at: string}>|null */
    private ?array $events = null;

    /** @var array{fields: array<string, string>, documents: array<string, array{message: string, created_at: string}>}|null */
    private ?array $flags = null;

    private ?bool $justCancelled = null;

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly Summary $summary,
        private readonly History $history,
        private readonly ReviewFlags $reviewFlags,
        private readonly DetailsValidator $detailsValidator,
        private readonly FieldRequirements $fieldRequirements,
        private readonly DocumentTypeRepository $documentTypeRepository,
        private readonly Storage $storage,
        private readonly DocumentPresenter $documentPresenter,
        private readonly GovernorateOptions $governorateOptions,
        private readonly ApplicationState $applicationState,
        private readonly Config $config,
        private readonly TimezoneInterface $timezone,
        private readonly ResolverInterface $localeResolver,
        private readonly UrlInterface $url
    ) {
    }

    public function getState(): string
    {
        $customer = $this->customer();

        if ($customer === null || !$this->accountReader->isApplicant($customer)) {
            return self::STATE_NONE;
        }

        return match ($this->accountReader->status($customer)) {
            ApplicationStatus::PENDING => $this->latestSubmissionEvent() === History::RESUBMITTED
                ? self::STATE_PENDING_AGAIN
                : self::STATE_PENDING,
            ApplicationStatus::REJECTED => self::STATE_REJECTED,
            ApplicationStatus::DECLINED => self::STATE_DECLINED,
            ApplicationStatus::APPROVED => self::STATE_APPROVED,
            ApplicationStatus::DRAFT => self::STATE_DRAFT,
            default => self::STATE_NONE,
        };
    }

    public function getAccountType(): string
    {
        $customer = $this->customer();

        return $customer === null ? '' : (string) $this->accountReader->accountType($customer);
    }

    /**
     * The status pill beside the title (Label 734:30xxx), or null for none.
     *
     * @return array{label: string, variant: string}|null variant: warning | brand | danger
     */
    public function getPill(): ?array
    {
        return match ($this->getState()) {
            self::STATE_DRAFT => ['label' => (string) __('Not finished'), 'variant' => 'warning'],
            self::STATE_PENDING, self::STATE_PENDING_AGAIN => [
                'label' => (string) __('Under review'),
                'variant' => 'warning',
            ],
            self::STATE_REJECTED => ['label' => (string) __('Needs changes'), 'variant' => 'danger'],
            self::STATE_DECLINED => ['label' => (string) __('Not approved'), 'variant' => 'danger'],
            self::STATE_APPROVED => [
                'label' => $this->getAccountType() === AccountType::DISTRIBUTOR
                    ? (string) __('Distributor account')
                    : (string) __('Company account'),
                'variant' => 'brand',
            ],
            default => null,
        };
    }

    public function getSubtitle(): string
    {
        return (string) match ($this->getState()) {
            self::STATE_NONE, self::STATE_DRAFT => __('Buy at special prices for your business, and request quotes with an Excel file.'),
            self::STATE_APPROVED => __('Your business account details and tools.'),
            default => __('Your business account request status and business details.'),
        };
    }

    /**
     * "استلمنا طلبك يوم …": the first submission for `pending`, the latest
     * resubmission for `pending_again`.
     */
    public function getSubmittedDate(): string
    {
        $events = $this->events();
        $latest = $this->history->latestSubmission($events);

        if ($latest !== null) {
            return $this->formatDate($latest['created_at'], true);
        }

        $customer = $this->customer();
        $submittedAt = $customer === null ? null : $this->accountReader->value($customer, Attributes::SUBMITTED_AT);

        return $submittedAt === null ? '' : $this->formatDate($submittedAt, true);
    }

    /**
     * "سجل الطلب: اتبعت 24 نوفمبر · محتاج تعديل 25 نوفمبر · اتعدّل واتبعت 26 نوفمبر"
     * (Figma 1604:87650). Approval is never in it: an approved account has no
     * pending page.
     */
    public function getHistoryLine(): string
    {
        $parts = [];

        foreach ($this->events() as $event) {
            $label = match ($event['event']) {
                History::SUBMITTED => __('Sent %1', $this->formatDate($event['created_at'], false)),
                History::CHANGES_REQUESTED => __('Needs changes %1', $this->formatDate($event['created_at'], false)),
                History::RESUBMITTED => __('Changed and sent %1', $this->formatDate($event['created_at'], false)),
                default => null,
            };

            if ($label !== null) {
                $parts[] = (string) $label;
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * The details table: the account type, then Summary's rows.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function getRows(): array
    {
        $customer = $this->customer();

        if ($customer === null) {
            return [];
        }

        $rows = [['label' => (string) __('Account type'), 'value' => (string) AccountType::label($this->getAccountType())]];

        foreach ($this->summary->rows($customer) as $row) {
            $rows[] = ['label' => $row['label'], 'value' => $row['value']];
        }

        return $rows;
    }

    /**
     * The uploaded documents the type is asked for, in the admin's order.
     *
     * @return array<int, array{label: string, name: string, view_url: string}>
     */
    public function getDocuments(): array
    {
        $customer = $this->customer();

        if ($customer === null) {
            return [];
        }

        $uploaded = $this->storage->documentsFor((int) $customer->getId());
        $documents = [];

        foreach ($this->documentTypeRepository->shownFor($this->getAccountType()) as $code => $type) {
            if (isset($uploaded[$code])) {
                $presented = $this->documentPresenter->present($uploaded[$code]);
                $documents[] = [
                    'label' => $this->documentTypeRepository->label($type),
                    'name' => $presented['name'],
                    'view_url' => $presented['view_url'],
                ];
            }
        }

        return $documents;
    }

    /**
     * The "محتاجين منك تعدّل:" bullets — the rejection reason, one per line.
     *
     * @return string[]
     */
    public function getReasons(): array
    {
        $customer = $this->customer();
        $reason = $customer === null ? null : $this->accountReader->value($customer, Attributes::REJECTION_REASON);

        if ($reason === null) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $reason) ?: []),
            static fn (string $line): bool => $line !== ''
        ));
    }

    /**
     * The rejected form's fields, in Figma's order (1604:87506): business
     * name, the registration numbers shown for the type, governorate,
     * address, business email. Each carries the admin's note, if any.
     *
     * @return array<int, array{name: string, label: string, placeholder: string, value: string, required: bool, kind: string, flag: string}>
     *         kind: text | numeric | email | governorate
     */
    public function getFormFields(): array
    {
        $customer = $this->customer();

        if ($customer === null) {
            return [];
        }

        $stored = $this->detailsValidator->storedInput($customer);
        $flags = $this->flags()['fields'];
        $websiteId = $customer->getWebsiteId() === null ? null : (int) $customer->getWebsiteId();

        $field = static fn (string $name, string $label, bool $required, string $kind, string $placeholder): array => [
            'name' => $name,
            'label' => $label,
            'placeholder' => $placeholder,
            'value' => $stored[$name] ?? '',
            'required' => $required,
            'kind' => $kind,
            'flag' => $flags[$name] ?? '',
        ];

        $type = $this->getAccountType();
        $fields = [$field(
            DetailsValidator::COMPANY_NAME,
            (string) __('Company / business name'),
            true,
            'text',
            (string) __('Enter the company or business name')
        )];

        foreach ($this->fieldRequirements->shownFields($type, $websiteId) as $name => $requirement) {
            $fields[] = $field(
                $name,
                $this->fieldRequirements->label($name, $type, $websiteId),
                $requirement === Requirement::REQUIRED,
                RegistrationField::isNumeric($name) ? 'numeric' : 'text',
                $this->fieldRequirements->placeholder($name, $type, $websiteId)
            );
        }

        $fields[] = $field(DetailsValidator::GOVERNORATE, (string) __('Governorate'), true, 'governorate', '');
        $fields[] = $field(
            DetailsValidator::ADDRESS,
            (string) __('Address'),
            true,
            'text',
            (string) __('Street, building number and area')
        );
        $fields[] = $field(DetailsValidator::BUSINESS_EMAIL, (string) __('Business email'), true, 'email', 'name@company.com');

        return $fields;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getGovernorates(): array
    {
        return $this->governorateOptions->toOptionArray();
    }

    /**
     * The rejected form's document slots, in the shape the shared slot
     * template takes. A slot carries the admin's note only while the file in
     * it is the one the admin flagged (ReviewFlags::appliesTo()).
     *
     * @return array<int, array{
     *     code: string,
     *     label: string,
     *     requirements: array<string, string>,
     *     document: array{id: int, type_code: string, name: string, size: string, view_url: string}|null,
     *     flag: string
     * }>
     */
    public function getDocumentSlots(): array
    {
        $customer = $this->customer();

        if ($customer === null) {
            return [];
        }

        $accountType = $this->getAccountType();
        $uploaded = $this->storage->documentsFor((int) $customer->getId());
        $flags = $this->flags()['documents'];
        $slots = [];

        foreach ($this->documentTypeRepository->shownFor($accountType) as $code => $type) {
            $code = (string) $code;
            $document = $uploaded[$code] ?? null;
            $flag = isset($flags[$code]) && $this->reviewFlags->appliesTo($flags[$code], $document)
                ? $flags[$code]['message']
                : '';

            $slots[] = [
                'code' => $code,
                'label' => $this->documentTypeRepository->label($type),
                'requirements' => [$accountType => $type->requirementFor($accountType)],
                'document' => $document !== null ? $this->documentPresenter->present($document) : null,
                'flag' => $flag,
            ];
        }

        return $slots;
    }

    public function getAcceptAttribute(): string
    {
        return implode(',', array_map(
            static fn (string $extension): string => '.' . $extension,
            array_keys(UploadValidator::ALLOWED)
        ));
    }

    public function getMaxFileSizeMb(): int
    {
        return (int) ($this->config->documentMaxBytes() / 1048576);
    }

    /**
     * True once, on the first render after a cancellation (Figma 1605:111295).
     */
    public function wasJustCancelled(): bool
    {
        return $this->justCancelled ??= $this->applicationState->consumeCancelled();
    }

    public function getJoinUrl(): string
    {
        return $this->url->getUrl('business/join', ['_secure' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getScriptConfig(): array
    {
        $secure = ['_secure' => true];

        return [
            'maxBytes' => $this->config->documentMaxBytes(),
            'endpoints' => [
                'upload' => $this->url->getUrl('business/document/upload', $secure),
                'remove' => $this->url->getUrl('business/document/remove', $secure),
                'resubmit' => $this->url->getUrl('business/application/resubmit', $secure),
                'cancel' => $this->url->getUrl('business/account/cancel', $secure),
            ],
        ];
    }

    private function latestSubmissionEvent(): ?string
    {
        return $this->history->latestSubmission($this->events())['event'] ?? null;
    }

    /**
     * @return array<int, array{event: string, created_at: string}>
     */
    private function events(): array
    {
        if ($this->events === null) {
            $customer = $this->customer();
            $this->events = $customer === null ? [] : $this->history->forCustomer((int) $customer->getId());
        }

        return $this->events;
    }

    /**
     * @return array{fields: array<string, string>, documents: array<string, array{message: string, created_at: string}>}
     */
    private function flags(): array
    {
        if ($this->flags === null) {
            $customer = $this->customer();
            $this->flags = $customer !== null && $this->getState() === self::STATE_REJECTED
                ? $this->reviewFlags->forCustomer((int) $customer->getId())
                : ['fields' => [], 'documents' => []];
        }

        return $this->flags;
    }

    /**
     * A UTC database timestamp as "24 نوفمبر 2026" (or "24 نوفمبر"), in the
     * store's timezone and locale, with English digits.
     */
    private function formatDate(string $utc, bool $withYear): string
    {
        try {
            $date = $this->timezone->date(new \DateTime($utc, new \DateTimeZone('UTC')));
        } catch (\Exception) {
            return '';
        }

        $formatter = new \IntlDateFormatter(
            $this->localeResolver->getLocale() . '@numbers=latn',
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
            \IntlDateFormatter::GREGORIAN,
            $withYear ? 'd MMMM y' : 'd MMMM'
        );

        return (string) $formatter->format($date);
    }

    private function customer(): ?CustomerInterface
    {
        if ($this->customerLoaded) {
            return $this->customer;
        }

        $this->customerLoaded = true;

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
