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
     * Of these models, which ones this product may NOT carry — the
     * many-valued form of isAllowed(), for the one SKU that fits several
     * models under several brands.
     *
     * ===========================================================================
     * THE RULE, UNCHANGED IN SUBSTANCE: AT LEAST ONE
     * ===========================================================================
     * A model linked to brands may only travel with one of them. A product
     * carries several brands, so a model is legal when ANY of the product's
     * brands is among that model's — and rejected only when the model is
     * linked and NONE of them is. A model linked to no brand stays
     * unconstrained, which is what lets the relation be filled in gradually.
     *
     * "At least one" rather than "all" is deliberate and is the only reading
     * the catalogue supports: a gasket set for نصر and بركنز carries both
     * brands, and a model belonging to one of them does not stop belonging
     * because the other is also on the product.
     *
     * A product's model list is legal when every entry in it is, so this
     * answers with the entries that are not — the callers name them, and a
     * message that names the offending model is the difference between a rule
     * somebody can satisfy and one they have to guess at.
     *
     * Returned in the order they were given, so an admin reading the error
     * sees them in the order they chose them. One query for the whole list,
     * whatever the number of brands.
     *
     * @param int[] $brandOptionIds the product's brands; [] is "no brand", which constrains nothing
     * @param int[] $modelOptionIds
     * @return int[] the subset none of these brands is linked to
     */
    public function rejectedModels(array $brandOptionIds, array $modelOptionIds): array;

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
