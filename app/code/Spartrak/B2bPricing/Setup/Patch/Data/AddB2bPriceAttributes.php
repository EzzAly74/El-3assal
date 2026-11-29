<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\Price as PriceBackend;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2bPricing\Model\Price\Audience;

/**
 * One price attribute per audience — two in all — which together with the
 * native `price` and `special_price` make the four prices a product carries.
 *
 * A business price is a negotiated net figure, so it needs no special and no
 * scheduling window; see Model\Price\Audience for why that replaced the
 * original eight-attribute design, and RemoveB2bSpecialPriceAttributes for
 * what happens to installs that already have the other six.
 *
 * WHY EAV ATTRIBUTES AND NOT A spartrak_b2b_product_price TABLE
 * =============================================================
 * The client manages 8,908 SKUs through Spartrak_DataTransfer's Excel sheets,
 * whose ColumnSet builds itself from the configured attribute list. A product
 * attribute therefore arrives for free in that round trip, in the product
 * form, in the product grid's "Update attributes" mass action, in Magento's
 * own import/export, and in website-scope resolution. A private table would
 * mean rebuilding all five, and would save nothing at index time — an
 * attribute costs one join in a set-based query either way.
 *
 * EVERY SETTING HERE IS COPIED FROM NATIVE `price`
 * ================================================
 * (Magento\Catalog\Setup\CategorySetup::getDefaultEntities(), lines 452-496.)
 * That is deliberate, not lazy:
 *
 *   backend Price      makes the value obey catalog/price/scope exactly as
 *                      the retail price does, instead of this module growing
 *                      a second, nearly-identical scope rule;
 *   SCOPE_WEBSITE      the same, on the EAV side: it is what makes
 *                      JoinAttributeProcessor resolve the value per website
 *                      in the index query;
 *   used_in_product_listing  product collections only select the attributes
 *                      flagged this way. Without it a category page would
 *                      render retail prices while the index it SORTS by held
 *                      B2B ones — the two disagreeing on the same screen;
 *   apply_to           simple, virtual and downloadable, matching the product
 *                      types the index modifier rewrites. A configurable
 *                      takes its price from its children, which carry these
 *                      attributes themselves.
 *
 * THE LABELS ARE ENGLISH, AND THAT IS NOT AN OVERSIGHT
 * ====================================================
 * The admin product form renders a field label as
 * `__($attribute->getDefaultFrontendLabel())`
 * (Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\Eav:671), so an
 * entry in this module's i18n/ar_EG.csv is what an Arabic admin sees. Store
 * labels (eav_attribute_label) would be the wrong tool — those are per store
 * VIEW, and the admin runs on store 0, so they would change nothing here.
 * Spartrak_Catalog's AddSpecFilterAttributes does write store labels, because
 * ITS attributes are rendered on the storefront, where `__()` is never
 * involved.
 */
class AddB2bPriceAttributes implements DataPatchInterface
{
    /**
     * Where the two fields appear on the product form. A group of their own
     * rather than inside "Prices": a price that only one kind of account ever
     * sees is one an admin mis-reads when it sits beside the retail one.
     */
    private const ATTRIBUTE_GROUP = 'B2B Pricing';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [];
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

        foreach ($this->definitions() as $code => $definition) {
            $eavSetup->addAttribute(Product::ENTITY, $code, $definition);
        }

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitions(): array
    {
        $definitions = [];
        $sortOrder = 10;

        foreach (Audience::all() as $accountType) {
            $label = $accountType === AccountType::COMPANY ? 'Company' : 'Distributor';

            $definitions[Audience::priceAttribute($accountType)] = array_merge(
                $this->common($label . ' Price', $sortOrder),
                [
                    'type' => 'decimal',
                    'input' => 'price',
                    'backend' => PriceBackend::class,
                    // The one an admin filters the product grid by: "which
                    // SKUs still have no distributor price?" is the question
                    // that drives filling 8,908 of them in.
                    'is_filterable_in_grid' => true,
                ]
            );

            $sortOrder += 10;
        }

        return $definitions;
    }

    /**
     * @return array<string, mixed>
     */
    private function common(string $label, int $sortOrder): array
    {
        return [
            'label' => $label,
            'required' => false,
            'user_defined' => false,
            'sort_order' => $sortOrder,
            'global' => ScopedAttributeInterface::SCOPE_WEBSITE,
            'group' => self::ATTRIBUTE_GROUP,
            'apply_to' => 'simple,virtual,downloadable',
            // Loaded with every product collection — see the class note.
            'used_in_product_listing' => true,
            // Not a shopper-facing field: the storefront reads the resolved
            // price, never the raw audience attribute.
            'visible_on_front' => false,
            'searchable' => false,
            'filterable' => false,
            'comparable' => false,
            'visible_in_advanced_search' => false,
            'used_for_sort_by' => false,
            'is_used_in_grid' => true,
            'is_visible_in_grid' => false,
            'is_filterable_in_grid' => false,
        ];
    }
}
