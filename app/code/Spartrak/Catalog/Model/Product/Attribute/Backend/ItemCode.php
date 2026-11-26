<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\Product\Attribute\Backend;

use Magento\Eav\Model\Entity\Attribute\Backend\AbstractBackend;
use Magento\Framework\DataObject;

/**
 * `item_code` and `item_code_2` — كود الصنف — product codes.
 *
 * A code may be SHARED by several products (business decision, 2026-10-20):
 * one part number can cover several catalogue items, and searching it lists
 * every one of them. Nothing here compares a code with other products'.
 *
 * Values are trimmed before they are stored. A code with a trailing space is
 * the same code to a person, and the search index matches whole codes, so
 * `SFT-13990 ` would otherwise not be found by `SFT-13990`.
 *
 * Empty is stored as NULL, never as '': an optional code left blank is simply
 * absent. REQUIRED is left to validate(), as core does it. Enforcing it on
 * every save would make any product still missing a code impossible to save
 * at all — including the stock and price edits that have nothing to do with it.
 */
class ItemCode extends AbstractBackend
{
    /**
     * @param DataObject $object
     * @return $this
     */
    public function beforeSave($object)
    {
        $code = $this->getAttribute()->getAttributeCode();
        $value = $object->getData($code);

        if ($value !== null) {
            $value = trim((string) $value);
            $object->setData($code, $value === '' ? null : $value);
        }

        return parent::beforeSave($object);
    }

    /**
     * @param DataObject $object
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function validate($object)
    {
        $code = $this->getAttribute()->getAttributeCode();
        $value = $object->getData($code);

        if ($value !== null) {
            $object->setData($code, trim((string) $value));
        }

        return parent::validate($object);
    }
}
