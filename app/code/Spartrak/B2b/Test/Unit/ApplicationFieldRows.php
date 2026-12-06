<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit;

use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Form\RegistrationField;

/**
 * Builds spartrak_b2b_application_field rows (what
 * ResourceModel\ApplicationField::rows() returns) from a compact map, so a
 * test states only what it cares about:
 *
 *   ['tax_card_company' => 'required', 'tax_card_label_ar' => 'رقم البطاقة']
 *
 * Keys are `<field>_<company|distributor>` for a requirement and
 * `<field>_<label_en|label_ar|placeholder_en|placeholder_ar>` for text.
 * A field not mentioned is not asked of either type.
 */
final class ApplicationFieldRows
{
    private function __construct()
    {
    }

    /**
     * @param array<string, string> $settings
     * @return array<string, array<string, mixed>>
     */
    public static function from(array $settings): array
    {
        $rows = [];
        $sort = 0;

        foreach (RegistrationField::all() as $field) {
            $sort += 10;
            $row = ['code' => $field, 'sort_order' => $sort];

            foreach (AccountType::all() as $type) {
                $row[$type . '_requirement'] = $settings[$field . '_' . $type] ?? 'hidden';
            }

            foreach (['label_en', 'label_ar', 'placeholder_en', 'placeholder_ar'] as $key) {
                $row[$key] = $settings[$field . '_' . $key] ?? '';
            }

            $rows[$field] = $row;
        }

        return $rows;
    }
}
