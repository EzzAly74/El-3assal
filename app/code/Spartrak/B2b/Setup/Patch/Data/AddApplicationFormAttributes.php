<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Setup\Patch\Data;

use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Model\Customer;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Eav\Model\Entity\Attribute\SetFactory as AttributeSetFactory;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\CustomerAddress\Model\Source\Governorate;

/**
 * The fields the storefront wizard collects beyond the original ten.
 *
 * Source: Figma "بيانات النشاط" (1618:51607) and "المستندات" (1618:51804),
 * inventoried in .claude/b2b-figma/01-join-wizard.md §9. Every one of these is
 * registered exactly like the original ten (AddB2bCustomerAttributes), and for
 * the same reason: `used_in_forms` is `adminhtml_customer` ONLY.
 *
 * Listing any of them in `customer_account_create` or
 * `customer_account_edit` would let Magento's own controllers write them
 * straight from a POST body. The wizard's controllers set them server-side
 * after validation instead — see Model\Application\DetailsValidator.
 */
class AddApplicationFormAttributes implements DataPatchInterface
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
        // Positions continue after the original ten (200-209).
        return [AddB2bCustomerAttributes::class];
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

        $customerSetup = $this->customerSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $attributeSetId = (int) $customerSetup->getEavConfig()
            ->getEntityType(CustomerMetadataInterface::ENTITY_TYPE_CUSTOMER)
            ->getDefaultAttributeSetId();
        $attributeGroupId = (int) $this->attributeSetFactory->create()->getDefaultGroupId($attributeSetId);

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

        // Business email and submitted-at are grid columns; the grid table
        // only gains them on reindex.
        $this->indexerRegistry->get(Customer::CUSTOMER_GRID_INDEXER_ID)->invalidate();

        return $this;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitions(): array
    {
        $hiddenFromGrid = ['is_used_in_grid' => false, 'is_visible_in_grid' => false];

        return [
            Attributes::AUTHORIZATION_NUMBER => $this->definition(
                'Authorization Number',
                'varchar',
                'text',
                210,
                $hiddenFromGrid
            ),
            Attributes::GOVERNORATE => $this->definition(
                'Business Governorate',
                'int',
                'select',
                211,
                ['source' => Governorate::class] + $hiddenFromGrid
            ),
            Attributes::ADDRESS => $this->definition(
                'Business Address',
                'varchar',
                'text',
                212,
                $hiddenFromGrid
            ),
            Attributes::BUSINESS_EMAIL => $this->definition(
                'Business Email',
                'varchar',
                'text',
                213,
                // Support looks companies up by the address they write from.
                ['is_filterable_in_grid' => true, 'is_searchable_in_grid' => true]
            ),
            Attributes::SUBMITTED_AT => $this->definition(
                'B2B Submitted At',
                'datetime',
                'date',
                214,
                // The review queue is worked oldest-first.
                ['is_filterable_in_grid' => true]
            ),
            Attributes::TERMS_ACCEPTED_AT => $this->definition(
                'B2B Terms Accepted At',
                'datetime',
                'date',
                215,
                $hiddenFromGrid
            ),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     *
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
