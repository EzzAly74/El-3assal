<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Setup\Patch\Data;

use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexer;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Drops the six attributes the original eight-attribute design created.
 *
 * WHY THEY WENT
 * =============
 * Each audience used to carry its own original price, its own special and a
 * from/to window on that special — six prices per product in all. The client
 * does not run time-limited campaigns for companies or distributors: a
 * business price is negotiated, it is a flat net figure, and it changes when
 * the negotiation changes, not on a schedule.
 *
 * Keeping the capability cost six columns in the Excel round trip over 8,908
 * SKUs, six fields on the product form, and six joins in the price-index
 * query — on every reindex, for a feature nobody would use. What remains is
 * `b2b_company_price` and `b2b_distributor_price`, each behaving as that
 * audience's special against the one shared list price. See
 * Model\Price\Audience.
 *
 * WHY A SEPARATE PATCH RATHER THAN EDITING THE FIRST ONE
 * ======================================================
 * AddB2bPriceAttributes has already run on any install that has these
 * attributes; Magento records it in `patch_list` and will never run it
 * again, so trimming it only changes what a FRESH install creates. This
 * patch is what reaches an install that already has the six.
 *
 * On a fresh install it runs immediately after the first patch and finds
 * nothing: EavSetup::removeAttribute() looks the attribute up before it
 * deletes, so an absent code is a no-op rather than an error.
 *
 * THIS DELETES DATA
 * =================
 * Removing an EAV attribute removes its values with it — any B2B special
 * price already keyed in goes too. That is safe here only because the
 * feature had not been priced when the design changed, and it is stated so
 * that nobody re-runs this patch on an install where it would not be.
 */
class RemoveB2bSpecialPriceAttributes implements DataPatchInterface
{
    /**
     * Written out rather than built from Audience, deliberately: these codes
     * no longer exist anywhere in the module, and a historical patch has to
     * keep naming them after the class that used to generate them has moved
     * on.
     */
    private const OBSOLETE_ATTRIBUTES = [
        'b2b_company_special_price',
        'b2b_company_special_from_date',
        'b2b_company_special_to_date',
        'b2b_distributor_special_price',
        'b2b_distributor_special_from_date',
        'b2b_distributor_special_to_date',
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory,
        private readonly EavConfig $eavConfig,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [AddB2bPriceAttributes::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        foreach (self::OBSOLETE_ATTRIBUTES as $code) {
            $eavSetup->removeAttribute(Product::ENTITY, $code);
        }

        // EavSetup writes straight to the tables, so the attribute objects
        // this request already resolved would otherwise outlive the rows.
        $this->eavConfig->clear();

        // Any index row computed from a B2B special is now wrong — the
        // formula no longer has that input. Cron picks the invalidation up;
        // `bin/magento indexer:reindex catalog_product_price` does it now.
        $this->indexerRegistry->get(PriceIndexer::INDEXER_ID)->invalidate();

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
