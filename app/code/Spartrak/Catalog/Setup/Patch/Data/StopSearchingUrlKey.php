<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\CatalogSearch\Model\Indexer\Fulltext;
use Magento\CatalogUrlRewrite\Setup\Patch\Data\UpdateUrlKeySearchable;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * The header search stops matching a product's URL KEY.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * Searching `E4NN-6714-AA` returned the piston whose Item Code it is, and a
 * gasket set with nothing to do with it. Traced on the live store by printing
 * the query Magento builds (quick_search_container) and querying the index
 * field by field: the gasket matched on `url_key`.
 *
 * Core's UpdateUrlKeySearchable makes `url_key` searchable, as a plain-words
 * `match`. This catalogue's product names are Arabic, which do not slug into a
 * Latin URL key, so the keys fall back to the SKU — and the SKUs are the ERP's
 * bare numbers (`0003`, `6714`). `E4NN-6714-AA` splits into `e4nn` + `6714` +
 * `aa`, and `6714` IS the gasket's whole URL key. Any code with a number in it
 * could pull in whichever product happens to have that number as its SKU.
 *
 * ===========================================================================
 * WHY TURNING IT OFF LOSES NOTHING
 * ===========================================================================
 * A shopper does not search by web address. Everything a URL key carries here
 * is already searchable where it belongs: the SKU through `sku` (whole-token,
 * so `6714` still finds that gasket exactly), and the name through `name`.
 * It is one clause fewer on every storefront query and one field fewer copied
 * into every product document.
 *
 * Product only. Categories are searched by a different mechanism, and core's
 * category flag is left as core set it.
 *
 * Takes effect when the search request config is rebuilt (setup:upgrade
 * cleans the config cache). The fulltext index is invalidated so a full
 * reindex also drops the field from each product's search document.
 */
class StopSearchingUrlKey implements DataPatchInterface
{
    private const ATTRIBUTE = 'url_key';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        if (!$eavSetup->getAttributeId(Product::ENTITY, self::ATTRIBUTE)) {
            return $this;
        }

        $eavSetup->updateAttribute(Product::ENTITY, self::ATTRIBUTE, 'is_searchable', 0);

        $this->indexerRegistry->get(Fulltext::INDEXER_ID)->invalidate();

        return $this;
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        // After core's own patch, so a fresh install cannot have core turn it
        // back on afterwards.
        return [UpdateUrlKeySearchable::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
