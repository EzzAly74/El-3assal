<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

/**
 * A product's `model` value, read — however the caller happens to be holding
 * it.
 *
 * ===========================================================================
 * WHY ONE PLACE AND NOT A `(int)` CAST AT EACH READER
 * ===========================================================================
 * Since Setup\Patch\Data\AllowManyModelsPerProduct, `model` is a MULTISELECT,
 * and a multiselect reaches its readers in three different shapes within one
 * request:
 *
 *   ['12', '13']   the admin form's POST, and anything that set the value as
 *                  a list. This is what `catalog_product_save_before` sees,
 *                  because core's ArrayBackend::beforeSave() — the thing that
 *                  joins it — runs later, inside the entity save.
 *   "12,13"        the stored value, and therefore getOrigData() and every
 *                  collection load.
 *   null / ''      no models.
 *
 * A reader that assumes one of the three is correct until the day it meets
 * another, and `(int) ['12','13']` is 1 — a real option id, belonging to a
 * real and entirely unrelated model. So the conversion is written once.
 *
 * The id list is SORTED and DE-DUPLICATED, which is what makes
 * `hasChanged()` able to compare two of them with `!==`: "12,13" and
 * ['13','12','13'] are the same set of models and must not read as an edit.
 */
class ModelValues
{
    /**
     * Magento's own separator for several values in one cell, both in storage
     * ("12,13" in catalog_product_entity_text) and in the product sheet
     * (ImportExport\Model\Import::DEFAULT_GLOBAL_MULTI_VALUE_SEPARATOR, which
     * Spartrak_DataTransfer's Importer passes unchanged).
     */
    public const SEPARATOR = ',';

    /**
     * The option ids in a stored or posted multiselect value, ascending and
     * without repeats.
     *
     * @return int[]
     */
    public static function toIds(mixed $value): array
    {
        $ids = [];

        foreach (self::parts($value) as $part) {
            $id = (int) trim($part);

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        ksort($ids);

        return array_values($ids);
    }

    /**
     * Did the set of models change between these two values?
     *
     * Written here rather than left to `Product::dataHasChangedFor()`, which
     * compares the ORIGINAL STRING with the POSTED ARRAY and therefore
     * answers "changed" for every save of every product that has a model —
     * turning a check meant to run on an edited pair into one that runs on
     * every product update, and reporting an old mismatch against a row
     * nobody touched.
     */
    public static function hasChanged(mixed $before, mixed $after): bool
    {
        return self::toIds($before) !== self::toIds($after);
    }

    /**
     * The individual labels in one sheet cell ("80, 1104"), in the order they
     * were typed, with the blanks dropped.
     *
     * Blanks are dropped rather than reported: a trailing separator or a
     * double space between two real models is a typing artefact, not a
     * statement about a model, and refusing a sheet over one would be the
     * pedantry CLAUDE.md §9 calls a hack in the other direction.
     *
     * @return string[]
     */
    public static function splitLabels(string $cell): array
    {
        $labels = [];

        foreach (explode(self::SEPARATOR, $cell) as $label) {
            $label = trim($label);

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /**
     * @return string[]
     */
    private static function parts(mixed $value): array
    {
        if ($value === null || $value === false || $value === '') {
            return [];
        }

        if (!is_array($value)) {
            return explode(self::SEPARATOR, (string) $value);
        }

        $parts = [];

        foreach ($value as $item) {
            // A nested array is not an option id and casting one would produce
            // 1, which IS an option id. Skipped, never guessed.
            if (!is_array($item) && !is_object($item)) {
                $parts[] = (string) $item;
            }
        }

        return $parts;
    }
}
