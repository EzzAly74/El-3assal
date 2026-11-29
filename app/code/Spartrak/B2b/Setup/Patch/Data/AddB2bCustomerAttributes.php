<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Setup\Patch\Data;

use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Model\Customer;
use Magento\Customer\Setup\CustomerSetup;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Eav\Model\Entity\Attribute\Set as AttributeSet;
use Magento\Eav\Model\Entity\Attribute\SetFactory as AttributeSetFactory;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\Config\Source\AccountType as AccountTypeSource;
use Spartrak\B2b\Model\Config\Source\ApplicationStatus as ApplicationStatusSource;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * The ten customer attributes a B2B application is made of.
 *
 * WHY EAV AND NOT COLUMNS ON customer_entity
 * ==========================================
 * Spartrak_CustomerAuth declares phone_number as a `static` attribute because
 * it needs a UNIQUE index on a real column — "one account per phone" is a
 * database constraint there, not a hope. None of these ten needs an index of
 * its own: they are read one customer at a time on the review screen, and in
 * bulk only from customer_grid_flat, which the grid indexer builds for us.
 * Plain EAV therefore costs nothing here and leaves a core table unaltered.
 *
 * WHY NONE OF THEM IS IN customer_account_create
 * ==============================================
 * `used_in_forms` is deliberately 'adminhtml_customer' ONLY. Magento's
 * registration controller writes every attribute listed in
 * customer_account_create straight from the POST body — so listing b2b_status
 * there would let anyone register with b2b_status=approved and buy the whole
 * catalogue at distributor prices. When the storefront application form is
 * built from Figma it will set these server-side, in its own controller,
 * after validating them. This list must stay as it is.
 *
 * AFTER THIS PATCH RUNS
 * =====================
 * The five grid-visible codes only appear in customer_grid_flat once the
 * customer_grid indexer rebuilds the table, so the patch invalidates it. Cron
 * will pick it up; `bin/magento indexer:reindex customer_grid` does it now.
 * Until then the application queue falls back to showing every customer —
 * see Model\ResourceModel\Application\Grid\Collection, which checks for the
 * column rather than letting the admin grid fatal.
 */
class AddB2bCustomerAttributes implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CustomerSetupFactory $customerSetupFactory,
        private readonly AttributeSetFactory $attributeSetFactory,
        private readonly IndexerRegistry $indexerRegistry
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

        /** @var CustomerSetup $customerSetup */
        $customerSetup = $this->customerSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $customerEntity = $customerSetup->getEavConfig()
            ->getEntityType(CustomerMetadataInterface::ENTITY_TYPE_CUSTOMER);
        $attributeSetId = (int) $customerEntity->getDefaultAttributeSetId();

        /** @var AttributeSet $attributeSet */
        $attributeSet = $this->attributeSetFactory->create();
        $attributeGroupId = (int) $attributeSet->getDefaultGroupId($attributeSetId);

        foreach ($this->definitions() as $code => $definition) {
            $customerSetup->addAttribute(Customer::ENTITY, $code, $definition);

            $attribute = $customerSetup->getEavConfig()->getAttribute(Customer::ENTITY, $code);
            $attribute->addData([
                'attribute_set_id' => $attributeSetId,
                'attribute_group_id' => $attributeGroupId,
                'used_in_forms' => ['adminhtml_customer'],
            ]);
            $attribute->save();
        }

        $this->moduleDataSetup->endSetup();

        $this->indexerRegistry->get(Customer::CUSTOMER_GRID_INDEXER_ID)->invalidate();

        return $this;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            Attributes::ACCOUNT_TYPE => $this->definition(
                'B2B Account Type',
                'varchar',
                'select',
                200,
                ['source' => AccountTypeSource::class, 'is_filterable_in_grid' => true]
            ),
            Attributes::STATUS => $this->definition(
                'B2B Application Status',
                'varchar',
                'select',
                201,
                ['source' => ApplicationStatusSource::class, 'is_filterable_in_grid' => true]
            ),
            Attributes::COMPANY_NAME => $this->definition(
                'Company Name',
                'varchar',
                'text',
                202,
                // Searchable: "which account is 'شركة النيل'?" is how support
                // finds a business customer, far more often than by email.
                ['is_filterable_in_grid' => true, 'is_searchable_in_grid' => true]
            ),
            Attributes::TAX_ID => $this->definition(
                'Tax Registration Number',
                'varchar',
                'text',
                203,
                ['is_filterable_in_grid' => true, 'is_searchable_in_grid' => true]
            ),
            Attributes::COMMERCIAL_REGISTER => $this->definition(
                'Commercial Register Number',
                'varchar',
                'text',
                204,
                ['is_used_in_grid' => false, 'is_visible_in_grid' => false]
            ),
            Attributes::CONTACT_PERSON => $this->definition(
                'Contact Person',
                'varchar',
                'text',
                205,
                ['is_used_in_grid' => false, 'is_visible_in_grid' => false]
            ),
            Attributes::BUSINESS_PHONE => $this->definition(
                'Business Phone',
                'varchar',
                'text',
                206,
                ['is_used_in_grid' => false, 'is_visible_in_grid' => false]
            ),
            Attributes::REJECTION_REASON => $this->definition(
                'B2B Rejection Reason',
                'text',
                'textarea',
                207,
                ['is_used_in_grid' => false, 'is_visible_in_grid' => false]
            ),
            Attributes::REVIEWED_AT => $this->definition(
                'B2B Reviewed At',
                'datetime',
                'date',
                208,
                ['is_filterable_in_grid' => true]
            ),
            Attributes::REVIEWED_BY => $this->definition(
                'B2B Reviewed By (admin user id)',
                'int',
                'text',
                209,
                ['is_used_in_grid' => false, 'is_visible_in_grid' => false]
            ),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function definition(
        string $label,
        string $type,
        string $input,
        int $position,
        array $overrides = []
    ): array {
        return array_merge(
            [
                'label' => $label,
                'type' => $type,
                'input' => $input,
                'required' => false,
                'visible' => true,
                'user_defined' => false,
                'system' => false,
                'position' => $position,
                'sort_order' => $position,
                'global' => true,
                'is_used_in_grid' => true,
                'is_visible_in_grid' => true,
                'is_filterable_in_grid' => false,
                'is_searchable_in_grid' => false,
            ],
            $overrides
        );
    }
}
