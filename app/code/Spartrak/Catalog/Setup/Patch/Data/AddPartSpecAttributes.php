<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Model\Entity\Attribute\Source\Table as TableSource;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\Catalog\Setup\ProductAttributePlacement;

/**
 * The spare-part specification filters that the ACTUAL catalogue justifies —
 * المنشأ, الشركة المصنعة, الموديل, المقاس, عدد السلندرات — plus the القطر
 * filter that AddSpecFilterAttributes already created but left switched off.
 *
 * ===========================================================================
 * WHY THESE FIVE AND NOT THE OTHERS
 * ===========================================================================
 * Every attribute here was chosen by reading the supplier import sheet that
 * built this catalogue (8,908 rows, joined to products on SKU 1:1), NOT from
 * a generic "automotive shop" checklist. A filter earns its place only when
 * the data to fill it already exists:
 *
 *   origin             المنشأ            country of manufacture / اصلي
 *   part_manufacturer  الشركة المصنعة    CNH, AGPO, MOREL, MAXIFORCE, ...
 *   model              الموديل           1104, 404, 80, 160, 6C, ...
 *   oversize           المقاس            STD, 010, 020, 030, 040, 050, 060
 *   cylinders          عدد السلندرات      3, 4, 6, ...
 *
 * DELIBERATELY NOT CREATED, because the catalogue has no data for them and
 * inventing it is the fabrication CLAUDE.md section 9 forbids:
 *
 *   Vehicle Make    — `brand` ALREADY IS the tractor make (فيات, جوندير,
 *                     فورد, دويتس, زيتور, نيوهولند, ماسي فيرجسون, ايفيكو).
 *                     A second one would split the same facet in two.
 *   Product Type    — the 423-category tree already is the part taxonomy,
 *                     and 7,532 products are assigned into it. An attribute
 *                     would restate the breadcrumb as a filter.
 *   Condition       — 8,908 rows contain 5 "مستعمل" and 12 "جديد". Marking
 *                     the rest "New" would be a guess presented as a fact.
 *   Warranty        — the string "ضمان" appears zero times in the catalogue.
 *                     (`warranty` exists from the Figma patch; it stays
 *                     empty and therefore invisible, which is correct.)
 *   Engine Capacity,
 *   Fuel, Transmission,
 *   Vehicle Year    — no column, no token, no reliable basis.
 *
 * ===========================================================================
 * SCHEMA IS CODE, DATA IS NOT — THE SAME SPLIT AS AddSpecFilterAttributes
 * ===========================================================================
 * This patch creates attributes with NO OPTIONS, exactly as its predecessor
 * does and for exactly the same reason. The option lists and the per-product
 * values are catalogue data: they arrived with the supplier sheet and they
 * live in the database, not in a PHP constant that would be stale the first
 * time a new manufacturer is stocked.
 *
 * Consequence, and it is the intended one: on a fresh install these five
 * filters exist and do nothing until products carry values. A filter with no
 * options is not rendered, so nothing looks broken — it is simply absent.
 *
 * ===========================================================================
 * `model` IS CONVERTED, NOT DUPLICATED
 * ===========================================================================
 *
 * >>> SUPERSEDED IN PART. Everything below about WHY `model` was converted
 * >>> rather than duplicated still holds and is still what this patch does.
 * >>> The conclusion that it must stay SINGLE-VALUED does not: the
 * >>> Elasticsearch objection recorded here applies to a field-type resolver
 * >>> this store does not run. Both engines shipped with 2.4.8 map a
 * >>> multiselect to a `keyword` field, which aggregates. See
 * >>> Setup\Patch\Data\AllowManyModelsPerProduct, which makes `model` a
 * >>> multiselect, with the class list that settles it. Read the section
 * >>> below as the history of that decision, not as the current rule.
 *
 * `model` already existed as a TEXT attribute holding 2,866 values from the
 * original import. Magento's layered navigation cannot bucket a text
 * attribute — it needs a select/multiselect with an option table — so the
 * choice was to convert the existing attribute or to create a second one
 * beside it. Converting wins: one facet, one set of values, no drift.
 *
 * It becomes a SELECT with backend_type `int`, which is not the obvious
 * choice and was not the first one. The source data has rows like
 * "1103 / 1104" and "403 / 404" meaning the part fits BOTH models, so a
 * multiselect is the better model of the domain — and it was tried first.
 *
 * IT CANNOT BE USED HERE, and the reason is worth recording because nothing
 * about it is obvious from the admin UI. OpenSearch decides a field's type
 * through Magento\Elasticsearch\...\FieldType\Resolver\IntegerType, whose
 * only question is AttributeAdapter::isIntegerType() —
 *
 *     return in_array($this->getAttribute()->getBackendType(), ['int', 'smallint'], true);
 *
 * A multiselect's backend_type is `varchar` (it stores "12,13"), so it fails
 * that test, falls through to DefaultResolver and is mapped as a TEXT field.
 * Magento then asks for a terms aggregation on it to build the filter, and
 * OpenSearch rejects the whole query:
 *
 *     Text fields are not optimised for operations that require per-document
 *     field data like aggregations and sorting ... all shards failed
 *
 * That is a 400 on the SEARCH REQUEST, not a missing filter: every category
 * page and every search page renders with no products at all. A filterable
 * multiselect is therefore unusable on this stack, whatever the admin lets
 * you tick.
 *
 * So `model` is single-valued, and a part that lists two compatible models
 * carries the FIRST. ~220 of 2,855 products lose their second model from the
 * filter; the full string stays readable in the product name. The trade is
 * deliberate: a narrower filter beats a store with no products on it.
 *
 * Verified safe before converting: `model` is referenced by no template, no
 * block and no third-party module in this install (Smartwave, Mageplaza and
 * the Spartrak theme were all checked), so nothing reads it expecting a
 * string.
 *
 * ===========================================================================
 * IDEMPOTENT
 * ===========================================================================
 * Re-running changes nothing: existing attributes are updated rather than
 * recreated, addAttributeToSet is a no-op when the attribute is already in
 * the set, and the label rows are deleted before they are re-inserted.
 */
class AddPartSpecAttributes implements DataPatchInterface
{
    /**
     * code => [admin label, Arabic store label, English store label, sort order].
     *
     * Sort orders continue the 100..140 block AddSpecFilterAttributes opened,
     * so the sidebar keeps one predictable order instead of two interleaved
     * ones.
     */
    private const ATTRIBUTES = [
        'origin' => ['Origin', 'المنشأ', 'Origin', 150],
        'part_manufacturer' => ['Part Manufacturer', 'الشركة المصنعة', 'Manufacturer', 160],
        'oversize' => ['Oversize Grade', 'المقاس', 'Oversize', 170],
        'cylinders' => ['Cylinders', 'عدد السلندرات', 'Cylinders', 180],
    ];

    /**
     * Attributes this patch does not create but must leave filterable.
     *
     * `diameter` was created by AddSpecFilterAttributes with is_filterable on,
     * and it is off in the database — an attribute with no options gets the
     * flag cleared the first time it is saved from the admin grid. Now that it
     * carries real bore sizes the flag has to go back on, and stay on.
     */
    private const ENABLE_ONLY = ['diameter'];

    /**
     * used_in_product_listing is ON so the PLP can render these from the
     * collection it already loaded. Leaving it off is the classic N+1: one
     * extra product load per card to read one integer.
     */
    private const FILTER_FLAGS = [
        'is_filterable' => 1,
        'is_filterable_in_search' => 1,
        'is_visible_on_front' => 1,
        'used_in_product_listing' => 1,
        'is_searchable' => 1,
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory,
        private readonly ProductAttributePlacement $placement
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $entityTypeId = (int) $eavSetup->getEntityTypeId(Product::ENTITY);

        foreach (self::ATTRIBUTES as $code => [$adminLabel, $arabicLabel, $englishLabel, $sortOrder]) {
            $existingId = $eavSetup->getAttributeId(Product::ENTITY, $code);

            if (!$existingId) {
                $eavSetup->addAttribute(Product::ENTITY, $code, [
                    'type' => 'int',
                    'input' => 'select',
                    'source' => TableSource::class,
                    'label' => $adminLabel,
                    'required' => false,
                    'user_defined' => true,
                    'visible' => true,
                    'comparable' => false,
                    'is_html_allowed_on_front' => false,
                    'used_for_sort_by' => false,
                    // A country of origin or a cylinder count is the same fact
                    // in every store view; only its LABEL is per-locale.
                    'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                    'group' => 'Product Details',
                    'sort_order' => $sortOrder,
                ]);

                $existingId = $eavSetup->getAttributeId(Product::ENTITY, $code);
            }

            if (!$existingId) {
                continue;
            }

            /*
             * ALWAYS through updateAttribute, never through addAttribute's
             * array — and this is the whole reason `diameter` shipped with
             * is_filterable = 0 despite AddSpecFilterAttributes asking for 1.
             *
             * addAttribute() runs its argument through
             * Magento\Catalog\Model\ResourceModel\Setup\PropertyMapper, which
             * reads the SHORT keys — `filterable`, `searchable`,
             * `visible_on_front`, `filterable_in_search` — and defaults each
             * to 0. An `is_filterable` key is not in that map, so it is
             * silently dropped and the column keeps its default. (The one
             * flag that did survive there, used_in_product_listing, is the
             * one whose key happens to match its column name.)
             *
             * updateAttribute() writes the column directly, so the real
             * column names work and the flags actually land.
             */
            foreach (self::FILTER_FLAGS as $flag => $value) {
                $eavSetup->updateAttribute(Product::ENTITY, $code, $flag, $value);
            }

            $this->placement->attachToEveryAttributeSet($eavSetup, $entityTypeId, (int) $existingId, $sortOrder);
            $this->placement->writeStoreLabels((int) $existingId, $arabicLabel, $englishLabel);
        }

        $this->convertModelToSelect($eavSetup, $entityTypeId);

        foreach (self::ENABLE_ONLY as $code) {
            if (!$eavSetup->getAttributeId(Product::ENTITY, $code)) {
                continue;
            }

            foreach (self::FILTER_FLAGS as $flag => $value) {
                $eavSetup->updateAttribute(Product::ENTITY, $code, $flag, $value);
            }
        }

        return $this;
    }

    /**
     * Turns the existing free-text `model` into a filterable select.
     *
     * backend_type moves varchar -> int, which is the whole point: it is the
     * only thing OpenSearch's field mapper looks at when deciding whether a
     * field can be aggregated (see the class docblock). The values themselves
     * move from catalog_product_entity_varchar to catalog_product_entity_int
     * as catalogue data, not here — this patch only changes the definition,
     * so it is safe to run before or after that load.
     */
    private function convertModelToSelect(EavSetup $eavSetup, int $entityTypeId): void
    {
        $attributeId = $eavSetup->getAttributeId(Product::ENTITY, 'model');

        if (!$attributeId) {
            return;
        }

        foreach ([
            'frontend_input' => 'select',
            'backend_type' => 'int',
            'backend_model' => null,
            'source_model' => TableSource::class,
            'frontend_label' => 'Model',
            'is_user_defined' => 1,
        ] + self::FILTER_FLAGS as $field => $value) {
            $eavSetup->updateAttribute(Product::ENTITY, 'model', $field, $value);
        }

        $this->placement->attachToEveryAttributeSet($eavSetup, $entityTypeId, (int) $attributeId, 190);
        $this->placement->writeStoreLabels((int) $attributeId, 'الموديل', 'Model');
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        // The five Figma filters must exist first: this patch switches
        // `diameter` back on, and that attribute is created there.
        return [AddSpecFilterAttributes::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
