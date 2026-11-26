<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Ui\Product\Form\Modifier;

use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\AbstractModifier;
use Magento\Framework\Stdlib\ArrayManager;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;

/**
 * THE ADMIN PRODUCT FORM'S MODEL PICKER, NARROWED TO THE CHOSEN BRAND.
 *
 * ===========================================================================
 * WHY A COMPONENT AND NOT MAGENTO'S OWN `filterBy`
 * ===========================================================================
 * Magento_Ui's select already filters one field by another — `filterBy` with a
 * `target` and a `field`, used by country/region. It cannot express this
 * relation, and the reason is in its own implementation
 * (Magento_Ui/js/form/element/select.js):
 *
 *     result = _.filter(source, function (item) {
 *         return item[field] === value || item.value === '';
 *     });
 *
 * One option, one scalar, strict equality. But a model belongs to MANY brands
 * — the customer's master data has "80" under Fiat, Russia and Zetor (see
 * Spartrak_Catalog's etc/db_schema.xml) — and an option cannot carry three
 * values in one property. So the rule is written out, once, in a component
 * that extends the stock multiselect and overrides nothing else.
 *
 * ===========================================================================
 * THE RULE IS THE SERVER'S RULE, NOT A SECOND ONE
 * ===========================================================================
 * Api\BrandModelLinksInterface: a model linked to brands may only be paired
 * with those brands; a model linked to NONE is unconstrained; no brand chosen
 * constrains nothing. The component applies exactly that, and it is a
 * CONVENIENCE — Observer\ValidateBrandModelPair still refuses a bad pair on
 * save, because a picker is not an enforcement point and JavaScript is not a
 * validator.
 *
 * ===========================================================================
 * A MODEL THE PRODUCT ALREADY CARRIES IS NEVER HIDDEN
 * ===========================================================================
 * The component keeps every currently-selected option in the list whatever the
 * brand says. Dropping one would delete it from the form, and the next save
 * would silently remove a model from the product — on exactly the legacy rows
 * whose pair predates the links, which is the data this relation was built to
 * clean up rather than destroy. The observer's own rule has the same shape: it
 * checks a pair only when somebody CHANGES it.
 *
 * ===========================================================================
 * COST
 * ===========================================================================
 * One query (`getAll()`, a few hundred rows) per product-form render, and a
 * map of option ids in the form's config. It is strictly smaller than the
 * option list Magento already renders for the same field, and it is admin
 * only — no storefront request touches this class.
 */
class ModelsOfBrand extends AbstractModifier
{
    /**
     * Where the component lives, in RequireJS terms.
     */
    private const COMPONENT = 'Spartrak_Catalog/js/product/models-of-brand';

    public function __construct(
        private readonly ArrayManager $arrayManager,
        private readonly BrandModelLinksInterface $links
    ) {
    }

    /**
     * @inheritDoc
     */
    public function modifyData(array $data): array
    {
        return $data;
    }

    /**
     * @inheritDoc
     */
    public function modifyMeta(array $meta): array
    {
        $path = $this->arrayManager->findPath(OptionLabels::MODEL, $meta, null, 'children');

        if ($path === null) {
            // No Model field on this attribute set, or the attribute does not
            // exist on this install. Nothing to narrow.
            return $meta;
        }

        if ($this->arrayManager->findPath(OptionLabels::BRAND, $meta, null, 'children') === null) {
            // Model without Brand on the same form: there is nothing to filter
            // BY, and a picker that filtered against a field the admin cannot
            // see would simply empty itself.
            return $meta;
        }

        $linked = $this->links->getAll();

        if ($linked === []) {
            /*
             * The relation has not been loaded yet. Every model is
             * unconstrained, so the filtered list would be the whole list —
             * and leaving the stock component in place means no map in the
             * config and no component to go wrong on a store that does not use
             * the relation at all.
             */
            return $meta;
        }

        return $this->arrayManager->merge(
            $path . static::META_CONFIG_PATH,
            $meta,
            [
                'component' => self::COMPONENT,
                'brandLinks' => $this->brandLinks($linked),
                'constrainedModels' => $this->constrainedModels($linked),
            ]
        );
    }

    /**
     * brand option id => its model option ids, as STRINGS.
     *
     * Strings on both sides of the comparison the component makes: an option's
     * `value` arrives from Magento's source model as a string, and JavaScript's
     * `===` between 80 and "80" is false — a mismatch that would hide every
     * model of every brand while looking like a correctly applied filter.
     *
     * @param array<int, int[]> $linked
     * @return array<string, string[]>
     */
    private function brandLinks(array $linked): array
    {
        $map = [];

        foreach ($linked as $brandId => $modelIds) {
            $map[(string) $brandId] = array_map('strval', $modelIds);
        }

        return $map;
    }

    /**
     * The models that are linked to at least one brand — the only ones the
     * rule constrains. Everything else stays on offer under every brand, which
     * is what lets the relation be filled in gradually.
     *
     * @param array<int, int[]> $linked
     * @return string[]
     */
    private function constrainedModels(array $linked): array
    {
        $constrained = [];

        foreach ($linked as $modelIds) {
            foreach ($modelIds as $modelId) {
                $constrained[(string) $modelId] = (string) $modelId;
            }
        }

        return array_values($constrained);
    }
}
