<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAuth\Setup\Patch\Data;

use Magento\Customer\Model\Customer;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\CustomerAuth\Model\Customer\Attribute\Backend\PhoneNumber;

/**
 * Makes the admin's customer grid and customer form work with the two phone
 * attributes AddPhoneAttributes created (reported: duplicated phones in the
 * grid, customers that cannot be updated or deleted).
 *
 * 1. `phone_number` gets Model\Customer\Attribute\Backend\PhoneNumber, so an
 *    admin edit is normalised to E.164 and checked for uniqueness with a
 *    readable error instead of a database exception.
 *
 * 2. `phone_verified_at` leaves the grid and the admin form. It is an audit
 *    timestamp written by the OTP flow, never something to type:
 *      - flagged `is_used_in_grid`, but a STATIC attribute the grid indexer
 *        does not declare is dropped from customer_grid_flat
 *        (Customer\Model\Indexer\AttributeProvider::merge()), while the
 *        listing still adds its column — an empty column, and an SQL error
 *        ("Unknown column") the moment anybody filters or sorts by it;
 *      - on the admin form it posts back in the admin locale's SHORT date
 *        format with no input filter and no datetime backend, which a static
 *        timestamp column cannot take — "Something went wrong while saving
 *        the customer" for every phone account under an Arabic admin locale,
 *        and a silently truncated time under an English one.
 *    The value stays in customer_entity and is still written by the OTP flow.
 *
 * `phone_number` STAYS in the grid; etc/indexer.xml now declares it, so the
 * column has data and can be filtered and searched. The core "Phone" column
 * (the default billing address's telephone) is removed from the listing by
 * view/adminhtml/ui_component/customer_listing.xml — one phone column, the
 * one the customer signs in with.
 *
 * The customer grid is invalidated so the admin is told to rebuild it; the
 * new column only fills on a full reindex.
 */
class RepairPhoneAttributesForAdmin implements DataPatchInterface
{
    private const GRID_FLAGS_OFF = [
        'is_used_in_grid' => 0,
        'is_visible_in_grid' => 0,
        'is_filterable_in_grid' => 0,
        'is_searchable_in_grid' => 0,
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CustomerSetupFactory $customerSetupFactory,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [AddPhoneAttributes::class];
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

        if ($customerSetup->getAttributeId(Customer::ENTITY, AddPhoneAttributes::ATTRIBUTE_PHONE_NUMBER)) {
            $customerSetup->updateAttribute(
                Customer::ENTITY,
                AddPhoneAttributes::ATTRIBUTE_PHONE_NUMBER,
                'backend_model',
                PhoneNumber::class
            );
        }

        $verifiedAtId = (int) $customerSetup->getAttributeId(
            Customer::ENTITY,
            AddPhoneAttributes::ATTRIBUTE_PHONE_VERIFIED_AT
        );

        if ($verifiedAtId) {
            foreach (self::GRID_FLAGS_OFF as $flag => $value) {
                $customerSetup->updateAttribute(
                    Customer::ENTITY,
                    AddPhoneAttributes::ATTRIBUTE_PHONE_VERIFIED_AT,
                    $flag,
                    $value
                );
            }

            $this->moduleDataSetup->getConnection()->delete(
                $this->moduleDataSetup->getTable('customer_form_attribute'),
                ['attribute_id = ?' => $verifiedAtId, 'form_code = ?' => 'adminhtml_customer']
            );
        }

        $this->indexerRegistry->get(Customer::CUSTOMER_GRID_INDEXER_ID)->invalidate();

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
