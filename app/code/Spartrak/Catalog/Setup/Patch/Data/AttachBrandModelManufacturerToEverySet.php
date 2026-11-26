<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Puts `brand`, `model` and `manufacturer` in EVERY product attribute set that
 * does not already have them.
 *
 * ===========================================================================
 * WHY: MAGENTO'S IMPORT SILENTLY DROPS ATTRIBUTES OUTSIDE THE SET
 * ===========================================================================
 * Found 2026-11-24 on the live store: a product sheet imported "successfully"
 * with a Manufacturer column, and not one product received a manufacturer.
 * CatalogImportExport's AbstractType::prepareAttributesWithDefaultValueForSave()
 * only writes the attributes of the row's attribute set; any other column is
 * thrown away without an error. `manufacturer` is Magento's own attribute and
 * was never placed in this store's sets, so every value went nowhere — and the
 * homepage manufacturer strip led to empty result pages.
 *
 * The three are the vocabularies the storefront navigates by (header, finder,
 * brand and manufacturer strips) and columns every product sheet carries
 * (Spartrak_DataTransfer ColumnSet::REQUIRED_ATTRIBUTES), so they belong on
 * every product, whatever its set.
 *
 * ONLY WHERE MISSING. EavSetup::addAttributeToSet() would MOVE an attribute
 * already in a set into the default group, rearranging the admin's product
 * form. So the sets that already have an attribute are left exactly as they
 * are; only the others get it, in their default group.
 *
 * After deploy, re-import the sheet: the rows whose manufacturer was dropped
 * still differ from the stored (empty) value, so they are imported again, and
 * the import reindexes those products itself.
 */
class AttachBrandModelManufacturerToEverySet implements DataPatchInterface
{
    /** code => sort order inside the default group */
    private const ATTRIBUTES = [
        'brand' => 185,
        'model' => 190,
        'manufacturer' => 195,
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        $connection = $this->moduleDataSetup->getConnection();
        $entityTypeId = (int) $eavSetup->getEntityTypeId(Product::ENTITY);
        $setIds = array_map('intval', $eavSetup->getAllAttributeSetIds($entityTypeId));

        foreach (self::ATTRIBUTES as $code => $sortOrder) {
            $attributeId = (int) $eavSetup->getAttributeId(Product::ENTITY, $code);

            if ($attributeId <= 0) {
                continue;
            }

            $present = array_map('intval', $connection->fetchCol(
                $connection->select()
                    ->from($this->moduleDataSetup->getTable('eav_entity_attribute'), ['attribute_set_id'])
                    ->where('entity_type_id = ?', $entityTypeId)
                    ->where('attribute_id = ?', $attributeId)
            ));

            foreach (array_diff($setIds, $present) as $setId) {
                $groupId = (int) $eavSetup->getDefaultAttributeGroupId($entityTypeId, $setId);

                if ($groupId > 0) {
                    $eavSetup->addAttributeToSet($entityTypeId, $setId, $groupId, $attributeId, $sortOrder);
                }
            }
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddPartSpecAttributes::class];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
