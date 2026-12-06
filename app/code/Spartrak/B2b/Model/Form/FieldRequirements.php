<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Form;

use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;

/**
 * The registration numbers of Step 3 as the admin set them in
 * B2B › Application Fields (client, 2026-12-03; previously Stores ›
 * Configuration): which ones each account type is asked for, which are
 * required, their order, and their labels and placeholders in both
 * languages.
 *
 * The storefront renders from this and the server validates against this, so
 * the two can never disagree about what is required. One query per request.
 *
 * The label falls back to the other language, then to RegistrationField's
 * built-in name, so a field is never drawn without one. The `$accountType`
 * and `$websiteId` parameters of label()/placeholder() are kept for the
 * callers; like the documents, the text is the same for both types and
 * global.
 */
class FieldRequirements
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(
        private readonly ApplicationFieldResource $resource,
        private readonly BilingualLabel $bilingualLabel
    ) {
    }

    /**
     * Every known field code, in the admin's order.
     *
     * @return string[]
     */
    public function fields(): array
    {
        $ordered = array_values(array_intersect(array_keys($this->rows()), RegistrationField::all()));

        // A field missing from the table (not seeded yet) still has a place.
        return array_values(array_unique(array_merge($ordered, RegistrationField::all())));
    }

    public function label(string $field, string $accountType = '', ?int $websiteId = null): string
    {
        $row = $this->rows()[$field] ?? [];

        return $this->bilingualLabel->choose(
            (string) ($row['label_en'] ?? ''),
            (string) ($row['label_ar'] ?? ''),
            (string) RegistrationField::label($field)
        );
    }

    /**
     * '' when the admin left both languages empty.
     */
    public function placeholder(string $field, string $accountType = '', ?int $websiteId = null): string
    {
        $row = $this->rows()[$field] ?? [];

        return $this->bilingualLabel->choose(
            (string) ($row['placeholder_en'] ?? ''),
            (string) ($row['placeholder_ar'] ?? '')
        );
    }

    public function requirement(string $field, string $accountType, ?int $websiteId = null): string
    {
        if (!AccountType::isB2b($accountType) || !in_array($field, RegistrationField::all(), true)) {
            return Requirement::HIDDEN;
        }

        return Requirement::from($this->rows()[$field][$accountType . '_requirement'] ?? null);
    }

    /**
     * The shown fields for a type, in display order, with their requirement.
     *
     * @return array<string, string> field => Requirement::OPTIONAL|REQUIRED
     */
    public function shownFields(string $accountType, ?int $websiteId = null): array
    {
        $shown = [];

        foreach ($this->fields() as $field) {
            $requirement = $this->requirement($field, $accountType, $websiteId);

            if (Requirement::isShown($requirement)) {
                $shown[$field] = $requirement;
            }
        }

        return $shown;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->rows ??= $this->resource->rows();
    }
}
