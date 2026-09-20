<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAddress\Setup\Patch\Data;

use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Customer\Setup\CustomerSetup;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Eav\Model\Entity\Attribute\Set as AttributeSet;
use Magento\Eav\Model\Entity\Attribute\SetFactory as AttributeSetFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Clears `is_user_defined` on `additional_phone`, and makes sure the attribute
 * is in the address attribute set.
 *
 * ===========================================================================
 * THE CHECKOUT HAS NEVER DRAWN THIS FIELD
 * ===========================================================================
 * Reported with a screenshot of the checkout's edit-address dialog: the form
 * shows الإسم الأول, اسم العائلة, المحافظة, تفاصيل العنوان and رقم الموبايل —
 * and no رقم اضافي — while the address card beside it prints the shopper's
 * additional number quite happily.
 *
 * Those are two different mechanisms and only one of them was ever working.
 *
 *   READ   the card takes the value off `address.customAttributes`, which is
 *          serialised from the address data model. Nothing about that path
 *          consults the checkout's form builder, so the number displays.
 *
 *   WRITE  the form is built by Magento\Checkout\Block\Checkout\LayoutProcessor,
 *          and `getAddressAttributes()` reads:
 *
 *              foreach ($attributes as $attribute) {
 *                  $code = $attribute->getAttributeCode();
 *                  if ($attribute->getIsUserDefined()) {
 *                      continue;                       // <- here
 *                  }
 *                  $elements[$code] = $this->attributeMapper->map($attribute);
 *
 *          AddAdditionalPhoneAttribute passes `user_defined => true`, so the
 *          attribute is skipped before `$elements` is built, never reaches
 *          AttributeMerger, and no field is emitted.
 *
 * `used_in_forms` including `customer_register_address` is necessary but not
 * sufficient: it gets the attribute INTO the collection that loop iterates, and
 * the loop then drops it.
 *
 * This also means two pieces of this module were dead code the whole time:
 * Plugin\ScopeAdditionalPhoneToCustomAttributes re-scoped a field that did not
 * exist, and Spartrak_Checkout's AddressFormLayout labelled one. Both are
 * correct, and both start doing something the moment this patch runs.
 *
 * ===========================================================================
 * SETTING IT FALSE IS ALSO WHAT PUTS THE ATTRIBUTE IN THE SET
 * ===========================================================================
 * The same flag gates EavSetup::addAttribute()'s set assignment:
 *
 *     if (!empty($attr['group']) || empty($attr['user_defined'])) { ...add to every set... }
 *
 * With `user_defined => true` and no `group`, neither half holds, so no row was
 * written to `eav_entity_attribute` at install time either. That matters
 * because AddressMetadata::getAllAttributesMetadata() asks for the attributes
 * of ATTRIBUTE_SET_ID_ADDRESS, and Eav\Model\Config::getEntityAttributes()
 * turns a non-zero set id into an INNER JOIN on that table — so an attribute
 * outside the set is invisible to getCustomAttributesMetadata(), and
 * AbstractExtensibleObject::setCustomAttribute() then discards it silently
 * (its `in_array` guard returns `$this` either way).
 *
 * HOW MUCH OF THAT IS ACTUALLY TRUE OF THIS DATABASE IS NOT KNOWN FROM HERE.
 * The card rendering the number is evidence that the read path works, which
 * suggests the set row exists after all — perhaps written by a later
 * `$attribute->save()`, whose `_afterSave` calls `saveInSetIncluding()`. The
 * assignment below is therefore written to be **idempotent and harmless**:
 * `saveInSetIncluding()` deletes the (attribute, set) row before inserting it,
 * so it either repairs a genuine gap or rewrites a row that was already right.
 * It is included because the flag change alone would leave a fresh install
 * without it, and because it costs one statement to be certain.
 *
 * ===========================================================================
 * WHY A SECOND PATCH RATHER THAN A FIX TO THE FIRST ONE
 * ===========================================================================
 * `AddAdditionalPhoneAttribute` has already run on every environment; its class
 * name is in `patch_list`, so Magento will not run it again no matter what it
 * says. Editing it would fix nothing that exists and would leave the repository
 * describing behaviour no database is in. A new patch is the mechanism Magento
 * provides for exactly this, and it converges fresh installs and existing ones
 * on the same state.
 *
 * ===========================================================================
 * IS `user_defined = 0` HONEST?
 * ===========================================================================
 * Yes, and it is what the field is. In Magento's vocabulary `is_user_defined`
 * means "a merchant created this in the admin at runtime", not "somebody other
 * than Magento wrote it". An attribute declared in a module's data patch, with
 * a real column behind it, relied on by templates and by the order conversion,
 * is a system attribute of this installation — the same reading
 * Spartrak_CustomerAuth's AddPhoneAttributes already applied to `phone_number`,
 * which passes `user_defined => false` for the same reason.
 *
 * It has a consequence worth stating: a system attribute cannot be deleted from
 * the admin (`Attribute::_beforeDelete` throws for anything not user-defined).
 * That is correct here — deleting it would silently break the checkout, the
 * address book and the order conversion.
 */
class RepairAdditionalPhoneRegistration implements DataPatchInterface
{
    private const ATTRIBUTE_CODE = 'additional_phone';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CustomerSetupFactory $customerSetupFactory,
        private readonly AttributeSetFactory $attributeSetFactory
    ) {
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddAdditionalPhoneAttribute::class];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        /** @var CustomerSetup $customerSetup */
        $customerSetup = $this->customerSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $attribute = $customerSetup->getEavConfig()
            ->getAttribute(AddressMetadataInterface::ENTITY_TYPE_ADDRESS, self::ATTRIBUTE_CODE);

        if (!$attribute->getId()) {
            // The dependency above guarantees the attribute exists by the time
            // this runs. Guarding anyway rather than letting a save on an empty
            // model create a half-formed row.
            $this->moduleDataSetup->endSetup();

            return $this;
        }

        $addressEntity = $customerSetup->getEavConfig()
            ->getEntityType(AddressMetadataInterface::ENTITY_TYPE_ADDRESS);

        // The entity's OWN default set, not AddressMetadataInterface's
        // ATTRIBUTE_SET_ID_ADDRESS constant. The two agree on a stock install,
        // and reading it from the entity is what keeps this correct on a
        // database where they do not.
        $attributeSetId = (int) $addressEntity->getDefaultAttributeSetId();

        /** @var AttributeSet $attributeSet */
        $attributeSet = $this->attributeSetFactory->create();
        $attributeGroupId = (int) $attributeSet->getDefaultGroupId($attributeSetId);

        $attribute->addData([
            // The line that puts the field on the checkout form.
            'is_user_defined' => 0,
            // Read by _afterSave's saveInSetIncluding(); see the header.
            'attribute_set_id' => $attributeSetId,
            'attribute_group_id' => $attributeGroupId,
            /**
             * Restated rather than left implicit. EAV's Attribute::_afterSave
             * rewrites `customer_form_attribute` only when this key is present
             * as an array, so passing it makes this patch state the whole
             * intended registration in one place instead of depending on what
             * the earlier patch left behind.
             */
            'used_in_forms' => [
                'adminhtml_customer_address',
                'customer_address_edit',
                'customer_register_address',
            ],
        ]);

        $attribute->save();

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
