<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Indexer\Product\Eav\Processor as ProductEavIndexer;
use Magento\CatalogSearch\Model\Indexer\Fulltext as FulltextIndexer;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Eav\Model\Entity\Attribute\Source\Table as TableSource;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * ONE SKU, MANY BRANDS — `brand` becomes a MULTISELECT.
 *
 * ===========================================================================
 * THE BUSINESS CASE, AND IT IS MEASURED, NOT ASSUMED
 * ===========================================================================
 * A gasket set fits both نصر and بركنز. An oil seal fits نيوهولند and فيات.
 * On parts like these the BRAND is the compatibility statement — there is no
 * model involved at all — and the business has been writing it that way for
 * years, with a slash:
 *
 *     طقم جوان بركنز نصر 65 4 سلندر   →  brand = "نصر / بركنز"
 *     فلتر زيت فيات 2 استيك نيوهولند  →  brand = "نيوهولند / فيات"
 *
 * A single-valued attribute could not hold that, so the import flattened it
 * into ONE option literally named "نصر / بركنز". The consequence is a live
 * defect: those products are findable under NEITHER brand, and the compounds
 * appear in the header's brand pane as logo-less non-brands.
 *
 * Measured on the supplier catalogue (.claude/skills/elassal/data/Import
 * Template Items Template.xlsx, 4,454 items): 11 of the 24 brand values are
 * compounds, covering 90 items.
 *
 * ===========================================================================
 * WHY THIS DOES NOT REPEAT THE PROBLEM `model` WAS KEPT AWAY FROM
 * ===========================================================================
 * Making BOTH brand and model multi-valued normally loses information: brands
 * [A, B] with models [X, Y] claims four combinations when only two may be
 * real, and there is nowhere to say which. That is the argument for a separate
 * fitment table (see .claude/fitment-implementation-brief.md).
 *
 * It does not apply here, and the catalogue says so:
 *
 *     one brand, one model            1,322 items
 *     one brand, many models            108 items
 *     MANY BRANDS, NO MODEL              90 items   <- all of the multi-brand
 *     many brands, one model              0 items
 *     MANY BRANDS AND MANY MODELS         0 items   <- the dangerous shape
 *
 * Zero. Not rare — absent. Every multi-brand part in this catalogue carries no
 * model, so there is nothing to multiply against and no pair to lose. The
 * fitment table was therefore NOT built; see
 * .claude/multi-brand-implementation-plan.md §1 for the full reasoning.
 *
 * If that ever changes — a part needing several brands AND several models —
 * this is the decision to revisit, not a bug to patch around.
 *
 * ===========================================================================
 * THE SWATCH LOGOS SURVIVE THIS, AND THAT WAS CHECKED
 * ===========================================================================
 * `brand` is a Visual Swatch whose per-option images drive the header pane,
 * the homepage strip and the brand page (ViewModel\BrandNavigation). Converting
 * it looks like it should destroy them. It does not, for two reasons that are
 * worth writing down because neither is obvious:
 *
 *   1. Swatch-ness is read from `catalog_eav_attribute.additional_data`
 *      (`swatch_input_type`), NOT from `frontend_input` —
 *      Magento\Swatches\Model\SwatchAttributeType. THIS PATCH DOES NOT TOUCH
 *      `additional_data`, so the attribute stays a visual swatch and
 *      BrandNavigation keeps resolving images by option id.
 *   2. The cleanup that deletes swatch rows
 *      (Model\Plugin\EavAttribute::convertSwatchToDropdown) only fires when
 *      `swatch_input_type` is `dropdown`, and
 *      Magento\Swatches\Model\ConvertSwatchAttributeFrontendInput only sets
 *      that for `select`. `multiselect` matches none of its cases, so nothing
 *      marks the attribute as converted and nothing is cleaned.
 *
 * Nor can this patch trigger either path: EavSetup::updateAttribute writes the
 * columns with a direct UPDATE, so no attribute MODEL is saved and no plugin
 * runs.
 *
 * WHAT IS GENUINELY LOST: the admin's swatch upload panel, which Magento offers
 * for `select` only (Swatches\Plugin\Eav\System\Config\Source\InputtypePlugin).
 * Existing logos keep working; a brand added AFTER this patch has no way to get
 * one until the Brands & Models screen grows a logo field. That is step 6 of
 * the plan and it must land before the business adds a brand.
 *
 * ===========================================================================
 * EVERYTHING ELSE IS THE SAME CONVERSION `model` ALREADY HAD
 * ===========================================================================
 * backend_type MUST be `text` — Magento's EAV filter indexer tests it by name
 * before it will index a multiselect, and then writes ONE ROW PER OPTION into
 * catalog_product_index_eav, which is why the part finder's queries keep
 * working unchanged. OpenSearch maps a multiselect to a `keyword` field, which
 * aggregates. See AllowManyModelsPerProduct for the full citation of both.
 *
 * The values move int -> text; the `int` rows are left in place, costing
 * nothing at runtime and keeping the conversion reversible.
 *
 * ===========================================================================
 * THE COMPOUND OPTIONS ARE NOT SPLIT HERE
 * ===========================================================================
 * "نصر / بركنز" is still one option after this patch — it is simply now one
 * entry in a list that can hold more. Splitting it rewrites catalogue data on
 * 90 products and is its own reviewable change (plan §6, step 3), deliberately
 * kept out of the schema change so that one can be rolled back without the
 * other.
 *
 * IDEMPOTENT. Re-running changes nothing: the copy skips rows the text table
 * already has, and the attribute update rewrites the same values.
 */
class AllowManyBrandsPerProduct implements DataPatchInterface
{
    public const CODE = 'brand';

    /**
     * The filter flags `brand` carries today, restated because this patch
     * rewrites the definition around them — AddPartSpecAttributes records what
     * happens when a filter quietly switches itself off.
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
        private readonly MetadataPool $metadataPool,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        $attributeId = (int) $eavSetup->getAttributeId(Product::ENTITY, self::CODE);

        if ($attributeId <= 0) {
            // No `brand` on this install. A legitimate state: this module
            // converts an attribute it does not create.
            return $this;
        }

        $this->moveValuesToText($attributeId);
        $this->makeMultiselect($eavSetup);
        $this->invalidateIndexers();

        return $this;
    }

    /**
     * Copies every stored option id from the select's table to the
     * multiselect's, leaving the source rows untouched.
     *
     * INSERT IGNORE on the unique (entity, attribute, store) key, so a value
     * already in the text table is KEPT. ON DUPLICATE KEY UPDATE would, on a
     * second run, write the old single option id over a list an admin had
     * since filled in — silently undoing the feature this patch exists for.
     *
     * The link column comes from the metadata pool rather than a hardcoded
     * `entity_id`: it is `row_id` on an installation with staging.
     */
    private function moveValuesToText(int $attributeId): void
    {
        $connection = $this->moduleDataSetup->getConnection();
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $source = $this->moduleDataSetup->getTable('catalog_product_entity_int');
        $target = $this->moduleDataSetup->getTable('catalog_product_entity_text');
        $columns = [$linkField, 'attribute_id', 'store_id', 'value'];

        $select = $connection->select()
            ->from(['source' => $source], [
                $linkField => 'source.' . $linkField,
                'attribute_id' => 'source.attribute_id',
                'store_id' => 'source.store_id',
                // One brand is a list of one.
                'value' => new \Zend_Db_Expr('CAST(source.value AS CHAR)'),
            ])
            ->where('source.attribute_id = ?', $attributeId)
            ->where('source.value IS NOT NULL');

        $connection->query(
            $connection->insertFromSelect($select, $target, $columns, AdapterInterface::INSERT_IGNORE)
        );
    }

    /**
     * The definition change. Through updateAttribute() for every field, never
     * addAttribute()'s array — see AddPartSpecAttributes for why that array
     * silently drops `is_filterable`.
     *
     * `additional_data` is NOT in this list and must never be: it carries
     * `swatch_input_type`, which is the whole reason the brand logos survive
     * (see the class header).
     */
    private function makeMultiselect(EavSetup $eavSetup): void
    {
        $fields = [
            'frontend_input' => 'multiselect',
            'backend_type' => 'text',
            // Joins the posted array into "12,13" and splits it on load.
            'backend_model' => ArrayBackend::class,
            'source_model' => TableSource::class,
        ] + self::FILTER_FLAGS;

        foreach ($fields as $field => $value) {
            $eavSetup->updateAttribute(Product::ENTITY, self::CODE, $field, $value);
        }
    }

    /**
     * INVALIDATED, NOT REINDEXED — the EAV filter index moves `brand` from its
     * select pass to its multiselect pass and rebuilds from a different table,
     * and the search index's OpenSearch mapping is written from the
     * attribute's definition. Running them here would put a full catalogue
     * reindex inside `setup:upgrade`, on a machine that may be serving
     * traffic. Marking them invalid hands that to the merchant's schedule.
     */
    private function invalidateIndexers(): void
    {
        foreach ([ProductEavIndexer::INDEXER_ID, FulltextIndexer::INDEXER_ID] as $indexerId) {
            try {
                $indexer = $this->indexerRegistry->get($indexerId);

                if (!$indexer->isInvalid()) {
                    $indexer->invalidate();
                }
            } catch (\InvalidArgumentException) {
                // Not registered on this install (a module disabled).
                continue;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        // `model` is converted there, and this patch is its twin: running them
        // in a known order keeps the two conversions comparable in the patch
        // log, and both depend on the attributes existing.
        return [AllowManyModelsPerProduct::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
