<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Checkout\Plugin\Quote;

use Magento\Framework\DataObject\Copy;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\ToOrderAddress;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Model\Order\Address as OrderAddress;

/**
 * Makes the `sales_convert_quote_address` → `to_order_address` fieldset carry
 * EVERY field it declares onto the placed order — not only core's.
 *
 * ===========================================================================
 * THE CORE BEHAVIOUR THIS CORRECTS (2.4.8)
 * ===========================================================================
 * ToOrderAddress::convert() reads the fieldset correctly, then hands the
 * values to DataObjectHelper::populateWithArray(), which keeps only keys that
 * have a SETTER on OrderAddressInterface:
 *
 *     $simpleData = array_intersect_key($simpleData, $setMethods);
 *
 * A column a module adds to sales_order_address has no interface setter, so
 * it is dropped with no error. On this store that lost, on every order:
 *   - Spartrak_PickupLocation's spartrak_pickup_* snapshot — the chosen
 *     depot's NAME and details. A listed depot was later rebuilt from its
 *     record (Observer\CompletePickupSnapshotOnPlacement), which hid the
 *     defect; a customer-added depot has no record, so its name was gone;
 *   - Spartrak_CustomerAddress's additional_phone.
 *
 * Each dropped field is written back from the quote address. fieldset.xml stays
 * the one list of what travels, so a field declared there later needs no change
 * here. A value the converter did set is never overwritten.
 */
class CarryFieldsetToOrderAddress
{
    private const FIELDSET = 'sales_convert_quote_address';
    private const ASPECT = 'to_order_address';

    public function __construct(
        private readonly Copy $objectCopyService
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterConvert(
        ToOrderAddress $subject,
        OrderAddressInterface $result,
        Address $object,
        $data = []
    ): OrderAddressInterface {
        if (!$result instanceof OrderAddress) {
            return $result;
        }

        $values = $this->objectCopyService->getDataFromFieldset(self::FIELDSET, self::ASPECT, $object);

        foreach ((array) $values as $key => $value) {
            if ($value !== null && !array_key_exists($key, $data) && $result->getData($key) === null) {
                $result->setData($key, $value);
            }
        }

        return $result;
    }
}
