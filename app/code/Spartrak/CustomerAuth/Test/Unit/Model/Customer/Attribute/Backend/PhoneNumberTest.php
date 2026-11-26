<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAuth\Test\Unit\Model\Customer\Attribute\Backend;

use Magento\Customer\Model\Attribute;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Spartrak\CustomerAuth\Model\Customer\Attribute\Backend\PhoneNumber;
use Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail;
use Spartrak\CustomerAuth\Model\Phone\Normalizer;

/**
 * @covers \Spartrak\CustomerAuth\Model\Customer\Attribute\Backend\PhoneNumber
 */
class PhoneNumberTest extends TestCase
{
    /**
     * @param string $stored the value in customer_entity now
     * @param bool $takenByAnother answer to the uniqueness query
     */
    private function backend(string $stored, bool $takenByAnother = false): PhoneNumber
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('limit')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnOnConsecutiveCalls($stored, $takenByAnother ? '9' : false);

        $resource = $this->createMock(CustomerResource::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getEntityTable')->willReturn('customer_entity');
        $resource->method('getEntityIdField')->willReturn('entity_id');

        $attribute = $this->createMock(Attribute::class);
        $attribute->method('getAttributeCode')->willReturn('phone_number');
        $attribute->method('getEntity')->willReturn($resource);

        $normalizer = $this->createMock(Normalizer::class);
        $normalizer->method('normalize')->willReturnCallback(
            static fn (string $in): string => $in === '01122334455' ? '+201122334455' : $in
        );

        $placeholder = $this->createMock(PlaceholderEmail::class);
        $placeholder->method('isPlaceholder')->willReturnCallback(
            static fn (?string $email): bool => str_ends_with((string) $email, '.invalid')
        );

        $backend = new PhoneNumber($normalizer, $placeholder);
        $backend->setAttribute($attribute);

        return $backend;
    }

    public function testALocalNumberTypedByAnAdminIsStoredInE164(): void
    {
        $customer = new DataObject(['id' => 3, 'phone_number' => ' 01122334455 ']);

        $this->backend('+201000000000')->beforeSave($customer);

        self::assertSame('+201122334455', $customer->getData('phone_number'));
    }

    public function testANumberAnotherCustomerHasIsRefusedReadably(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('already belongs to another customer');

        $this->backend('+201000000000', true)->beforeSave(
            new DataObject(['id' => 3, 'phone_number' => '01122334455'])
        );
    }

    public function testAnUnchangedNumberIsNotRevalidated(): void
    {
        // A legacy value the normaliser would reject must not block other edits.
        $customer = new DataObject(['id' => 3, 'phone_number' => '12345']);

        $this->backend('12345')->beforeSave($customer);

        self::assertSame('12345', $customer->getData('phone_number'));
    }

    public function testThePhoneOfAPhoneOnlyAccountCannotBeCleared(): void
    {
        $this->expectException(LocalizedException::class);

        $this->backend('+201122334455')->beforeSave(new DataObject([
            'id' => 3,
            'phone_number' => '',
            'email' => 'phone-201122334455@phone.sparetrak.invalid',
        ]));
    }

    public function testAnAccountWithARealEmailMayDropItsPhone(): void
    {
        $customer = new DataObject(['id' => 3, 'phone_number' => '', 'email' => 'ezz@example.com']);

        $this->backend('+201122334455')->beforeSave($customer);

        self::assertNull($customer->getData('phone_number'));
    }
}
