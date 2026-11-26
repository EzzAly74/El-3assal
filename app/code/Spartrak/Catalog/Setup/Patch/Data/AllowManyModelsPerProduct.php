<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\CatalogSearch\Model\Indexer\Fulltext as FulltextIndexer;
use Magento\Catalog\Model\Indexer\Product\Eav\Processor as ProductEavIndexer;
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
 * ONE SKU, MANY MODELS — `model` becomes a MULTISELECT.
 *
 * ===========================================================================
 * THE BUSINESS CASE
 * ===========================================================================
 * A spare part is not made for one machine. The same water pump fits the 80
 * and the 1104; the same liner fits half a brand's range. The supplier sheet
 * that built this catalogue says so out loud — it carries rows like
 * "1103 / 1104" and "403 / 404" — and until now the catalogue could not: the
 * attribute held one option, so a part that fits two models was findable under
 * one of them and invisible under the other.
 *
 * The brand -> model relation still governs which models a SKU may carry:
 * every one of them must belong to the product's brand (or be unlinked, which
 * means unconstrained). That rule is unchanged in substance and is now applied
 * per model — see Api\BrandModelLinksInterface and the two enforcement points,
 * Observer\ValidateBrandModelPair and Model\BrandModel\ProductRowValidator.
 *
 * BRAND STAYS SINGLE-VALUED, and that is a decision, not an oversight. It is a
 * Visual Swatch whose per-option logos drive the header's brand pane, the
 * homepage strip and the brand page (ViewModel\BrandNavigation) — and Magento
 * only offers swatches on a single-select attribute. Making it a multiselect
 * would take the logo away from the admin's own screen, which CLAUDE.md §7
 * forbids: admin owns the content.
 *
 * ===========================================================================
 * THE ELASTICSEARCH OBJECTION, AND WHY IT DOES NOT APPLY ON 2.4.8
 * ===========================================================================
 * AddPartSpecAttributes records that a multiselect was tried first and
 * abandoned, because `Resolver\IntegerType` only looks at `backend_type` —
 * a multiselect is not `int`, so it was said to fall through to
 * `DefaultResolver`, be mapped as a TEXT field, and make every terms
 * aggregation (i.e. every layered-navigation filter) fail the whole search
 * request.
 *
 * That chain is real for `Magento\Elasticsearch\Model\Adapter\FieldMapper\
 * Product\FieldProvider\FieldType\Resolver\CompositeResolver` — integer,
 * datetime, float, default — but that composite is NOT the one this store
 * runs. Both engines shipped with 2.4.8 (`opensearch`, `elasticsearch8`) wire
 * their field mapper to `elasticsearch5FieldProvider` (module-open-search
 * etc/di.xml, module-elasticsearch-8 etc/di.xml), whose resolver is
 * `Elasticsearch5\...\FieldType\Resolver\CompositeResolver` — and that one
 * opens with KeywordType:
 *
 *     if (($attribute->isComplexType() || ...) && !$attribute->isBooleanType())
 *         return ...INTERNAL_DATA_TYPE_KEYWORD;
 *
 * `isComplexType()` is true for `select` AND `multiselect`
 * (Product\AttributeAdapter). So `model` is mapped as a **keyword** field,
 * which is exactly what terms aggregations are for, and an array of option ids
 * in one keyword field is the shape OpenSearch handles natively.
 *
 * The values reach it correctly too: `BatchDataMapper\ProductDataMapper`
 * explodes a multiselect's stored "12,13" into separate values before
 * indexing.
 *
 * ===========================================================================
 * backend_type MUST BE `text`, NOT `varchar`
 * ===========================================================================
 * Not a style choice — it is what Magento's own EAV filter indexer tests:
 *
 *     Catalog\Model\ResourceModel\Product\Indexer\Eav\Source
 *         ::_getIndexableAttributes(true)
 *     $select->where('ea.backend_type = ?', 'text')
 *            ->where('ea.frontend_input = ?', 'multiselect');
 *
 * and `_prepareMultiselectIndex()` then reads the values from
 * `catalog_product_entity_text` and writes ONE ROW PER OPTION into
 * `catalog_product_index_eav`. That is the table the part finder reads
 * (Spartrak_Homepage's CascadeModelIndex / CascadeCategoryIndex), so the
 * cascade keeps working on a multi-model product with no change at all: a
 * product with two models simply appears under both.
 *
 * `backend_model` is ArrayBackend, core's own, which is what joins the posted
 * array into "12,13" on save and splits it again on load.
 *
 * ===========================================================================
 * THE VALUES MOVE, THE OLD ROWS STAY
 * ===========================================================================
 * A select stores its option id in `catalog_product_entity_int`; a multiselect
 * stores its list in `catalog_product_entity_text`. Every existing value is
 * copied across, verbatim — one option id per product becomes a one-element
 * list, which is the same fact. Nothing is parsed, split or guessed: a product
 * whose supplier row named two models still names one here, and the second is
 * added by whoever knows it, through the product sheet.
 *
 * The `int` rows are LEFT IN PLACE. Nothing reads them once `backend_type` is
 * `text` — no collection join, no indexer, no export — so they cost nothing at
 * runtime, and keeping them makes the conversion reversible. That is the same
 * policy RetirePartManufacturer applied to its attribute's values, for the
 * same reason: a change to a live catalogue should leave a way back.
 *
 * ===========================================================================
 * IDEMPOTENT, AND SAFE TO RUN BEFORE OR AFTER A CATALOGUE LOAD
 * ===========================================================================
 * The copy skips a row the text table already has (ON DUPLICATE KEY), the
 * attribute update is a write of the same values, and re-running changes
 * nothing. Both affected indexers are invalidated rather than run, so the
 * reindex happens where the merchant schedules it instead of inside a
 * deployment.
 */
class AllowManyModelsPerProduct implements DataPatchInterface
{
    public const CODE = 'model';

    /**
     * The flags AddPartSpecAttributes set, restated because this patch
     * rewrites the definition around them and a filter that quietly switched
     * itself off is the exact failure that patch's own comment records.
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
            // No `model` on this install — AddPartSpecAttributes converts an
            // attribute it does not create, so this is a legitimate state.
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
     * already in the text table is KEPT. That is the difference between
     * idempotent and destructive: ON DUPLICATE KEY UPDATE would, on a second
     * run, write the old single option id over a list an admin had since
     * filled in, silently undoing the feature this patch exists for.
     *
     * The link column is read from the metadata pool, not hardcoded as
     * `entity_id`: it is `row_id` on an installation with staging, and a
     * hardcoded name would fail there with a column error in the middle of a
     * deployment.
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
                // The text column takes a string; the option id is the whole
                // list, because one model is a list of one.
                'value' => new \Zend_Db_Expr('CAST(source.value AS CHAR)'),
            ])
            ->where('source.attribute_id = ?', $attributeId)
            ->where('source.value IS NOT NULL');

        $connection->query(
            $connection->insertFromSelect($select, $target, $columns, AdapterInterface::INSERT_IGNORE)
        );
    }

    /**
     * The definition change itself. Through updateAttribute() for every field,
     * never addAttribute()'s array — see AddPartSpecAttributes for why that
     * array silently drops `is_filterable`.
     */
    private function makeMultiselect(EavSetup $eavSetup): void
    {
        $fields = [
            'frontend_input' => 'multiselect',
            'backend_type' => 'text',
            // Joins the posted array into "12,13" and splits it on load.
            'backend_model' => ArrayBackend::class,
            'source_model' => TableSource::class,
            'is_user_defined' => 1,
        ] + self::FILTER_FLAGS;

        foreach ($fields as $field => $value) {
            $eavSetup->updateAttribute(Product::ENTITY, self::CODE, $field, $value);
        }
    }

    /**
     * INVALIDATED, NOT REINDEXED.
     *
     * Both indexes genuinely change: the EAV filter index moves `model` from
     * its select pass to its multiselect pass and rebuilds its rows from a
     * different table, and the search index's OpenSearch mapping for the field
     * is written from the attribute's definition. Until they are rebuilt the
     * filter and the part finder read stale rows.
     *
     * Running them here would put a full catalogue reindex inside
     * `setup:upgrade`, during a deployment window, on a machine that may be
     * the one serving traffic. Marking them invalid hands that to the
     * merchant's own schedule — and Magento's admin says out loud that they
     * are waiting.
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
                // The indexer is not registered on this install (a module
                // disabled). Nothing to invalidate, and nothing to report.
                continue;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        // `model` is a select with an option table only after that patch ran;
        // converting a free-text attribute straight to a multiselect would
        // copy strings into an option list.
        return [AddPartSpecAttributes::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
