<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\ViewModel;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Application\DetailsValidator;
use Spartrak\B2b\Model\Application\Draft;
use Spartrak\B2b\Model\Config;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\Document\UploadValidator;
use Spartrak\B2b\Model\DocumentType;
use Spartrak\B2b\Model\DocumentTypeRepository;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\Terms\TermsRepository;
use Spartrak\B2bStorefront\Model\DocumentPresenter;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * Everything the join wizard's template needs, prepared — the template only
 * loops and escapes (CLAUDE.md §8: no business logic in .phtml).
 *
 * ===========================================================================
 * THE PAGE RENDERS EVERY STEP, FOR BOTH ACCOUNT TYPES
 * ===========================================================================
 * The account type is chosen in Step 1 and can be changed until submit, and a
 * guest has no account (so nothing saved) until Step 2. So Step 3's fields,
 * Step 4's slots and the policy/terms text are rendered for BOTH types, each
 * slot carrying its requirement per type as data attributes, and the script
 * shows the set for the selected type. The page never re-requests markup
 * when the shopper changes their mind — one HTML response, no template in JS.
 *
 * The DOM cost is small: three registration fields and a handful of document
 * slots, each a few nodes.
 */
class Wizard implements ArgumentInterface
{
    public const STEP_TYPE = 'type';

    public const STEP_LOGIN = 'login';

    public const STEP_DETAILS = 'details';

    public const STEP_DOCUMENTS = 'documents';

    /** Tags the admin's terms HTML may use on the storefront; everything else is stripped. */
    private const TERMS_ALLOWED_TAGS = [
        'section', 'div', 'span', 'h2', 'h3', 'h4', 'p', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'a', 'br',
    ];

    private ?CustomerInterface $customer = null;

    private bool $customerLoaded = false;

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly Draft $draft,
        private readonly DetailsValidator $detailsValidator,
        private readonly FieldRequirements $fieldRequirements,
        private readonly DocumentTypeRepository $documentTypeRepository,
        private readonly Storage $storage,
        private readonly DocumentPresenter $documentPresenter,
        private readonly TermsRepository $termsRepository,
        private readonly GovernorateOptions $governorateOptions,
        private readonly Config $config,
        private readonly Escaper $escaper,
        private readonly UrlInterface $url
    ) {
    }

    public function isSignedIn(): bool
    {
        return $this->customerSession->isLoggedIn();
    }

    /**
     * The step order. Signed-in shoppers skip "بيانات الدخول" (Figma
     * 1651:64968, "3 steps, no login step").
     *
     * @return array<int, array{code: string, label: string, icon: string}>
     */
    public function getSteps(): array
    {
        $steps = [['code' => self::STEP_TYPE, 'label' => (string) __('Account type'), 'icon' => 'store']];

        if (!$this->isSignedIn()) {
            $steps[] = ['code' => self::STEP_LOGIN, 'label' => (string) __('Login details'), 'icon' => 'user'];
        }

        $steps[] = ['code' => self::STEP_DETAILS, 'label' => (string) __('Business details'), 'icon' => 'details'];
        $steps[] = ['code' => self::STEP_DOCUMENTS, 'label' => (string) __('Documents'), 'icon' => 'documents'];

        return $steps;
    }

    /**
     * Where the page opens: Step 1 for a new applicant, otherwise where the
     * draft left off (Spartrak_B2b Draft::resumeStep()).
     */
    public function getInitialStep(): string
    {
        $customer = $this->customer();

        if ($customer === null || !$this->accountReader->isDraft($customer)) {
            return self::STEP_TYPE;
        }

        return $this->draft->resumeStep($customer) === Draft::STEP_DOCUMENTS
            ? self::STEP_DOCUMENTS
            : self::STEP_DETAILS;
    }

    /**
     * The draft's type, or company — Figma's default selection (1618:51419).
     */
    public function getSelectedType(): string
    {
        $customer = $this->customer();
        $type = $customer !== null ? $this->accountReader->accountType($customer) : null;

        return $type ?? AccountType::COMPANY;
    }

    /**
     * @return array<int, array{code: string, label: string, icon: string}>
     */
    public function getAccountTypes(): array
    {
        return [
            ['code' => AccountType::COMPANY, 'label' => (string) AccountType::label(AccountType::COMPANY), 'icon' => 'store'],
            [
                'code' => AccountType::DISTRIBUTOR,
                'label' => (string) AccountType::label(AccountType::DISTRIBUTOR),
                'icon' => 'warehouse',
            ],
        ];
    }

    /**
     * Step 1's policy heading. The policy IS the terms (client rule 4).
     */
    public function getPolicyTitle(string $accountType): string
    {
        return $accountType === AccountType::DISTRIBUTOR
            ? (string) __('Distributor account policy')
            : (string) __('Company account policy');
    }

    /**
     * The admin's terms HTML for a type, reduced to an allow-list of tags so
     * a pasted script or inline handler is inert. Safe to print as-is.
     */
    public function getTermsHtml(string $accountType): string
    {
        $html = $this->termsRepository->contentFor($accountType);

        return $html === '' ? '' : $this->escaper->escapeHtml($html, self::TERMS_ALLOWED_TAGS);
    }

    /**
     * Step 3's registration-number fields, each with its requirement, label
     * and placeholder for BOTH account types (admin-configured; the page
     * switches between them with the type); fields neither type is asked for
     * are left out entirely.
     *
     * @return array<int, array{name: string, label: string, labels: array<string, string>,
     *     placeholders: array<string, string>, numeric: bool, value: string,
     *     requirements: array<string, string>}>
     */
    public function getRegistrationFields(): array
    {
        $stored = $this->storedDetails();
        $fields = [];

        foreach ($this->fieldRequirements->fields() as $field) {
            $requirements = [];
            $labels = [];
            $placeholders = [];

            foreach (AccountType::all() as $type) {
                $requirements[$type] = $this->fieldRequirements->requirement($field, $type);
                $labels[$type] = $this->fieldRequirements->label($field, $type);
                $placeholders[$type] = $this->fieldRequirements->placeholder($field, $type);
            }

            if (!array_filter($requirements, [Requirement::class, 'isShown'])) {
                continue;
            }

            $fields[] = [
                'name' => $field,
                'label' => (string) RegistrationField::label($field),
                'labels' => $labels,
                'placeholders' => $placeholders,
                'numeric' => RegistrationField::isNumeric($field),
                'value' => $stored[$field] ?? '',
                'requirements' => $requirements,
            ];
        }

        return $fields;
    }

    /**
     * A stored Step 3 value, for pre-filling a resumed draft.
     */
    public function getDetail(string $field): string
    {
        return $this->storedDetails()[$field] ?? '';
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getGovernorates(): array
    {
        return $this->governorateOptions->toOptionArray();
    }

    /**
     * Step 4's slots: every active document either type is asked for, with
     * its requirement per type and, for a resumed draft, the file already in
     * it.
     *
     * @return array<int, array{code: string, label: string, requirements: array<string, string>,
     *     document: array<string, mixed>|null}>
     */
    public function getDocumentSlots(): array
    {
        $types = [];

        foreach (AccountType::all() as $accountType) {
            foreach ($this->documentTypeRepository->shownFor($accountType) as $code => $type) {
                $types[$code] = $type;
            }
        }

        uasort(
            $types,
            static fn (DocumentType $a, DocumentType $b): int => [$a->getSortOrder(), $a->getTypeId()]
                <=> [$b->getSortOrder(), $b->getTypeId()]
        );

        $customer = $this->customer();
        $uploaded = $customer !== null ? $this->storage->documentsFor((int) $customer->getId()) : [];
        $slots = [];

        foreach ($types as $code => $type) {
            $requirements = [];

            foreach (AccountType::all() as $accountType) {
                $requirements[$accountType] = $type->requirementFor($accountType);
            }

            $slots[] = [
                'code' => (string) $code,
                'label' => $this->documentTypeRepository->label($type),
                'requirements' => $requirements,
                'document' => isset($uploaded[$code]) ? $this->documentPresenter->present($uploaded[$code]) : null,
            ];
        }

        return $slots;
    }

    public function getMaxFileSizeMb(): int
    {
        return (int) ($this->config->documentMaxBytes() / 1048576);
    }

    /**
     * For the file input's `accept` — a hint to the picker; the server
     * sniffs the real type regardless.
     */
    public function getAcceptAttribute(): string
    {
        return implode(',', array_map(
            static fn (string $extension): string => '.' . $extension,
            array_keys(UploadValidator::ALLOWED)
        ));
    }

    /**
     * Endpoints and limits for the wizard script.
     *
     * @return array<string, mixed>
     */
    public function getScriptConfig(): array
    {
        $secure = ['_secure' => true];

        return [
            'signedIn' => $this->isSignedIn(),
            'initialStep' => $this->getInitialStep(),
            'accountType' => $this->getSelectedType(),
            'maxBytes' => $this->config->documentMaxBytes(),
            'endpoints' => [
                'otpSend' => $this->url->getUrl('spartrak_auth/otp/send', $secure),
                'otpVerify' => $this->url->getUrl('spartrak_auth/otp/verify', $secure),
                'createAccount' => $this->url->getUrl('business/account/createPost', $secure),
                'type' => $this->url->getUrl('business/application/type', $secure),
                'details' => $this->url->getUrl('business/application/details', $secure),
                'upload' => $this->url->getUrl('business/document/upload', $secure),
                'remove' => $this->url->getUrl('business/document/remove', $secure),
                'submit' => $this->url->getUrl('business/application/submit', $secure),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function storedDetails(): array
    {
        $customer = $this->customer();

        return $customer !== null && $this->accountReader->isDraft($customer)
            ? $this->detailsValidator->storedInput($customer)
            : [];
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
