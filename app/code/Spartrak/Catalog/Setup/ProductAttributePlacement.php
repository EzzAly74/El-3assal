<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup;

use Magento\Eav\Setup\EavSetup;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Puts a product attribute where this catalogue's attributes go: into every
 * attribute set, with an Arabic label for the Arabic store views and an
 * English one for the English store views.
 *
 * Shared by the attribute patches rather than repeated in each, so two patches
 * cannot write labels or attach sets two different ways.
 */
class ProductAttributePlacement
{
    private const XML_PATH_LOCALE = 'general/locale/code';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Into each set's default group. addAttributeToSet() is a no-op when the
     * attribute is already there, so this is safe to repeat.
     */
    public function attachToEveryAttributeSet(
        EavSetup $eavSetup,
        int $entityTypeId,
        int $attributeId,
        int $sortOrder
    ): void {
        foreach ($eavSetup->getAllAttributeSetIds($entityTypeId) as $setId) {
            $groupId = $eavSetup->getDefaultAttributeGroupId($entityTypeId, (int) $setId);

            if (!$groupId) {
                continue;
            }

            $eavSetup->addAttributeToSet($entityTypeId, (int) $setId, (int) $groupId, $attributeId, $sortOrder);
        }
    }

    /**
     * The per-store-view label, chosen by each store's locale.
     */
    public function writeStoreLabels(int $attributeId, string $arabic, string $english): void
    {
        $labelStores = $this->getStoreIdsByLanguage();
        $rows = [];

        foreach ($labelStores['ar'] as $storeId) {
            $rows[] = ['attribute_id' => $attributeId, 'store_id' => $storeId, 'value' => $arabic];
        }

        foreach ($labelStores['en'] as $storeId) {
            $rows[] = ['attribute_id' => $attributeId, 'store_id' => $storeId, 'value' => $english];
        }

        if ($rows === []) {
            return;
        }

        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('eav_attribute_label');

        // Delete-then-insert rather than upsert: the table has no unique key
        // on (attribute_id, store_id), so a second run would otherwise stack
        // duplicate labels.
        $connection->delete($table, [
            'attribute_id = ?' => $attributeId,
            'store_id IN (?)' => array_column($rows, 'store_id'),
        ]);

        $connection->insertMultiple($table, $rows);
    }

    /**
     * Store ids grouped by the language of their configured locale.
     *
     * @return array{ar: int[], en: int[]}
     */
    private function getStoreIdsByLanguage(): array
    {
        $grouped = ['ar' => [], 'en' => []];

        foreach ($this->storeManager->getStores() as $store) {
            $locale = strtolower((string) $this->scopeConfig->getValue(
                self::XML_PATH_LOCALE,
                ScopeInterface::SCOPE_STORE,
                $store->getId()
            ));

            if (str_starts_with($locale, 'ar')) {
                $grouped['ar'][] = (int) $store->getId();
            } elseif (str_starts_with($locale, 'en')) {
                $grouped['en'][] = (int) $store->getId();
            }
        }

        return $grouped;
    }
}
