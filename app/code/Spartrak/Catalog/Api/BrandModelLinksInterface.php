<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Api;

use Magento\Framework\Exception\LocalizedException;

/**
 * The brand -> model relation: which `model` options belong to which `brand`
 * option (table spartrak_brand_model, see etc/db_schema.xml).
 *
 * The ONE entry point every consumer uses — the finder's Model list, the admin
 * page, the Excel import, the product-sheet and product-save checks — so the
 * rule for what a link means lives in exactly one place.
 *
 * ===========================================================================
 * THE RULE: A LINKED MODEL IS CONSTRAINED, AN UNLINKED ONE IS NOT
 * ===========================================================================
 * A model with at least one brand linked may only be paired with one of those
 * brands. A model with NO brand linked is unconstrained. The same holds from
 * the brand side for the finder: a brand with no linked models falls back to
 * the models its products carry.
 *
 * That is what lets the relation arrive gradually. Loading the customer's
 * master data constrains the brands and models it names, and nothing else
 * breaks while the rest of the catalogue catches up.
 */
interface BrandModelLinksInterface
{
    /**
     * Model option ids linked to a brand, ascending.
     *
     * @return int[]
     */
    public function getModelIds(int $brandOptionId): array;

    /**
     * Brand option ids a model is linked to, ascending.
     *
     * @return int[]
     */
    public function getBrandIds(int $modelOptionId): array;

    /**
     * Reads the brands of many models in one query, so a caller about to check
     * a whole sheet does not ask once per row. Purely a performance hint.
     *
     * @param int[] $modelOptionIds
     */
    public function preloadModels(array $modelOptionIds): void;

    /**
     * Whether a product may carry this brand together with this model.
     *
     * True when the pair is linked, or when the model has no brand linked at
     * all (see the interface docblock). Zero on either side is always allowed:
     * a product without a brand or without a model has no pair to check.
     */
    public function isAllowed(int $brandOptionId, int $modelOptionId): bool;

    /**
     * Every link, as brand option id => model option ids.
     *
     * @return array<int, int[]>
     */
    public function getAll(): array;

    /**
     * Replaces the full model list of each given brand, in one transaction.
     * Brands not in the map are left untouched; an empty list unlinks every
     * model of that brand.
     *
     * Every id is checked against its attribute first: a brand id that is not
     * a `brand` option, or a model id that is not a `model` option, rejects
     * the whole call and writes nothing.
     *
     * @param array<int, int[]> $modelIdsByBrand brand option id => model option ids
     * @throws LocalizedException
     */
    public function replace(array $modelIdsByBrand): void;
}
