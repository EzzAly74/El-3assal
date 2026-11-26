<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Test\Unit\Model;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Customer\Model\Data\Customer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\State\UserLockedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Spartrak\SocialLogin\Model\AccountResolver;
use Spartrak\SocialLogin\Model\Google\Identity;
use Spartrak\SocialLogin\Model\ResourceModel\SocialLink;

/**
 * @covers \Spartrak\SocialLogin\Model\AccountResolver
 */
class AccountResolverTest extends TestCase
{
    private SocialLink $links;
    private CustomerRepositoryInterface $repository;
    private AccountManagementInterface $accountManagement;
    private AuthenticationInterface $authentication;

    /** @var array<int, array{0: int, 1: string}> */
    private array $linked = [];

    private ?CustomerInterface $created = null;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists('Magento\Customer\Api\Data\CustomerInterfaceFactory')) {
            eval('namespace Magento\Customer\Api\Data;'
                . ' class CustomerInterfaceFactory { public function create(array $data = []) { return null; } }');
        }
    }

    protected function setUp(): void
    {
        $this->links = $this->createMock(SocialLink::class);
        $this->links->method('link')->willReturnCallback(function (int $customerId, string $provider, string $subject): void {
            $this->linked[] = [$customerId, $subject];
        });
        $this->repository = $this->createMock(CustomerRepositoryInterface::class);
        $this->accountManagement = $this->createMock(AccountManagementInterface::class);
        $this->authentication = $this->createMock(AuthenticationInterface::class);
    }

    private function resolver(): AccountResolver
    {
        $factory = $this->getMockBuilder('Magento\Customer\Api\Data\CustomerInterfaceFactory')
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $factory->method('create')->willReturnCallback(
            fn (): CustomerInterface => $this->created = $this->newCustomer()
        );

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new AccountResolver(
            $this->links,
            $this->repository,
            $factory,
            $this->accountManagement,
            $this->authentication,
            $storeManager
        );
    }

    private function newCustomer(?int $id = null): CustomerInterface
    {
        /** @var Customer $customer */
        $customer = (new ObjectManager($this))->getObject(Customer::class);

        if ($id !== null) {
            $customer->setId($id);
        }

        return $customer;
    }

    private static function identity(string $email = 'shopper@example.com', bool $verified = true, string $given = 'محمد', string $family = ''): Identity
    {
        return new Identity('sub-1', $email, $verified, $given, $family, trim($given . ' ' . $family));
    }

    public function testLinkedIdentitySignsInAsThatCustomerWhateverTheEmail(): void
    {
        $this->links->method('findCustomerId')->willReturn(7);
        $this->repository->expects(self::once())->method('getById')->with(7)->willReturn($this->newCustomer(7));
        $this->repository->expects(self::never())->method('get');

        self::assertSame(7, (int) $this->resolver()->resolveGoogle(self::identity('changed@example.com'))->getId());
        self::assertSame([], $this->linked);
    }

    public function testVerifiedEmailOfExistingCustomerIsLinked(): void
    {
        $this->links->method('findCustomerId')->willReturn(null);
        $this->repository->method('get')->with('shopper@example.com', 1)->willReturn($this->newCustomer(9));

        self::assertSame(9, (int) $this->resolver()->resolveGoogle(self::identity())->getId());
        self::assertSame([[9, 'sub-1']], $this->linked);
    }

    public function testUnverifiedEmailNeverClaimsAnAccount(): void
    {
        $this->links->method('findCustomerId')->willReturn(null);
        $this->repository->expects(self::never())->method('get');

        $this->expectException(LocalizedException::class);

        $this->resolver()->resolveGoogle(self::identity(verified: false));
    }

    public function testNewCustomerIsCreatedConfirmedAndLinked(): void
    {
        $this->links->method('findCustomerId')->willReturn(null);
        $this->repository->method('get')->willThrowException(new NoSuchEntityException());

        $this->accountManagement->expects(self::once())->method('createAccount')
            ->willReturnCallback(function (CustomerInterface $customer, ?string $password): CustomerInterface {
                self::assertNull($password);
                $created = $this->newCustomer(11);
                $created->setConfirmation('key-abc');

                return $created;
            });
        $this->accountManagement->expects(self::once())->method('activateById')
            ->with(11, 'key-abc')->willReturn($this->newCustomer(11));

        $customer = $this->resolver()->resolveGoogle(self::identity());

        self::assertSame(11, (int) $customer->getId());
        self::assertSame('shopper@example.com', $this->created?->getEmail());
        // A one-word Google name fills both, rather than an invented surname.
        self::assertSame(['محمد', 'محمد'], [$this->created?->getFirstname(), $this->created?->getLastname()]);
        self::assertSame(1, $this->created?->getWebsiteId());
        self::assertSame([[11, 'sub-1']], $this->linked);
    }

    public function testLockedAccountIsRefused(): void
    {
        $this->links->method('findCustomerId')->willReturn(7);
        $this->repository->method('getById')->willReturn($this->newCustomer(7));
        $this->authentication->method('isLocked')->with(7)->willReturn(true);

        $this->expectException(UserLockedException::class);

        $this->resolver()->resolveGoogle(self::identity());
    }
}
