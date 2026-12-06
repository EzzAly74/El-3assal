<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit;

use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Api\Data\AttributeMetadataInterface;
use Magento\Customer\Model\Data\Customer;
use Magento\Framework\Api\AttributeValue;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * Builds the REAL customer data object (Magento\Customer\Model\Data\Customer)
 * for unit tests, with every B2B attribute registered as a custom attribute.
 *
 * Why not a CustomerInterface mock: the real object silently DROPS a
 * setCustomAttribute() for a code its metadata does not list, and a mock
 * would hide exactly that kind of difference (project lesson, see
 * .claude memory "test against real Magento models").
 */
trait RealCustomer
{
    /**
     * @param array<string, string> $attributes
     */
    private function realCustomer(int $id, array $attributes, ?TestCase $test = null): Customer
    {
        $test ??= $this;

        $metadata = [];
        foreach (Attributes::application() as $code) {
            $attribute = $test->createMock(AttributeMetadataInterface::class);
            $attribute->method('getAttributeCode')->willReturn($code);
            $metadata[] = $attribute;
        }

        $metadataService = $test->createMock(CustomerMetadataInterface::class);
        $metadataService->method('getCustomAttributesMetadata')->willReturn($metadata);

        $attributeValueFactory = $test->createMock(AttributeValueFactory::class);
        $attributeValueFactory->method('create')->willReturnCallback(static fn () => new AttributeValue());

        $customer = new Customer(
            $test->createMock(ExtensionAttributesFactory::class),
            $attributeValueFactory,
            $metadataService
        );
        $customer->setId((string) $id);
        $customer->setWebsiteId(1);
        $customer->setGroupId(1);

        foreach ($attributes as $code => $value) {
            $customer->setCustomAttribute($code, $value);
        }

        return $customer;
    }
}
