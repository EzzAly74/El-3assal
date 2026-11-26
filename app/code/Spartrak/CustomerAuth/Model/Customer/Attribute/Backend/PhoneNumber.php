<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAuth\Model\Customer\Attribute\Backend;

use Magento\Eav\Model\Entity\AbstractEntity;
use Magento\Eav\Model\Entity\Attribute\Backend\AbstractBackend;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail;
use Spartrak\CustomerAuth\Model\Phone\Normalizer;

/**
 * `phone_number` — the customer's SIGN-IN identifier — made safe to edit from
 * the admin.
 *
 * ===========================================================================
 * WHY (reported: "update does not work" on the admin customer grid)
 * ===========================================================================
 * Every storefront path (registration, phone change) normalises the number to
 * E.164 and checks it is free before saving. The admin's customer form and
 * the grid's inline edit wrote whatever was typed:
 *
 *   - `01122334455` was stored as typed, and the customer could no longer
 *     sign in — the login looks the number up in E.164;
 *   - a number another account already had hit the UNIQUE index on
 *     customer_entity.phone_number and surfaced as "Something went wrong while
 *     saving the customer", with no hint which field or why;
 *   - an empty grid cell posted back by inline edit cleared the number, and a
 *     phone-only account (placeholder email) was left with no way to sign in.
 *
 * beforeSave() runs for every EAV save of the customer — repository, admin
 * Save, inline edit — so the rule holds in one place for all of them.
 *
 * ONLY A CHANGED VALUE IS CHECKED. The stored value is read from the table
 * (CustomerRepository saves a fresh model, so origData cannot be trusted), and
 * an unchanged number is left exactly as it is: a legacy value that would no
 * longer pass normalisation must not make every other edit to that customer
 * impossible.
 */
class PhoneNumber extends AbstractBackend
{
    public function __construct(
        private readonly Normalizer $normalizer,
        private readonly PlaceholderEmail $placeholderEmail
    ) {
    }

    /**
     * @param DataObject $object
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave($object)
    {
        $code = $this->getAttribute()->getAttributeCode();

        if (!$object->hasData($code)) {
            return parent::beforeSave($object);
        }

        $value = trim((string) $object->getData($code));
        $stored = $this->storedValue($object);

        if ($value === '') {
            if ($stored !== '' && $this->placeholderEmail->isPlaceholder((string) $object->getData('email'))) {
                throw new LocalizedException(__(
                    'This customer signs in with their phone number and has no email address, '
                    . 'so the phone number cannot be removed.'
                ));
            }

            $object->setData($code, null);

            return parent::beforeSave($object);
        }

        if ($value === $stored) {
            return parent::beforeSave($object);
        }

        // InvalidPhoneNumberException is a LocalizedException whose message is
        // written for a person — the admin sees it as the save error.
        $normalized = $this->normalizer->normalize($value);
        $object->setData($code, $normalized);

        if ($normalized !== $stored && $this->isTakenByAnother($object, $normalized)) {
            throw new LocalizedException(
                __('Phone number %1 already belongs to another customer.', $normalized)
            );
        }

        return parent::beforeSave($object);
    }

    private function storedValue(DataObject $object): string
    {
        $entity = $this->getAttribute()->getEntity();
        $id = (int) $object->getId();

        if ($id <= 0 || !$entity instanceof AbstractEntity) {
            return '';
        }

        $connection = $entity->getConnection();
        $select = $connection->select()
            ->from($entity->getEntityTable(), [$this->getAttribute()->getAttributeCode()])
            ->where($entity->getEntityIdField() . ' = ?', $id);

        return trim((string) $connection->fetchOne($select));
    }

    private function isTakenByAnother(DataObject $object, string $phone): bool
    {
        $entity = $this->getAttribute()->getEntity();

        if (!$entity instanceof AbstractEntity) {
            return false;
        }

        $connection = $entity->getConnection();
        $select = $connection->select()
            ->from($entity->getEntityTable(), [$entity->getEntityIdField()])
            ->where($this->getAttribute()->getAttributeCode() . ' = ?', $phone)
            ->where($entity->getEntityIdField() . ' <> ?', (int) $object->getId())
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }
}
