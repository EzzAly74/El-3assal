<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Test\Unit\Plugin\Customer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Controller\Account\EditPost;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Api\AttributeValue;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Spartrak\CustomerAccount\Model\Account\FieldErrors;
use Spartrak\CustomerAccount\Plugin\Customer\RevertClearedEmailToPlaceholder;
use Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail;

/**
 * @covers \Spartrak\CustomerAccount\Plugin\Customer\RevertClearedEmailToPlaceholder
 */
class RevertClearedEmailToPlaceholderTest extends TestCase
{
    private const PLACEHOLDER = 'phone-201122334455@phone.sparetrak.invalid';

    private HttpRequest $request;

    protected function setUp(): void
    {
        // The real request: the plugin depends on how Http::getParam() and
        // getParams() resolve a user param against the POST body.
        $this->request = (new ObjectManager($this))->getObject(HttpRequest::class);
        $this->request->setMethod('POST');
    }

    /**
     * @param array<string, string> $post
     */
    private function post(array $post): void
    {
        foreach ($post as $key => $value) {
            $this->request->setPostValue($key, $value);
        }
    }

    private function plugin(string $storedEmail, ?string $phone, bool $expectRefusal = false): RevertClearedEmailToPlaceholder
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getEmail')->willReturn($storedEmail);
        $customer->method('getStoreId')->willReturn(1);
        $customer->method('getCustomAttribute')->willReturn(
            $phone === null ? null : (new AttributeValue())->setAttributeCode('phone_number')->setValue($phone)
        );

        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->method('getById')->willReturn($customer);

        $session = $this->getMockBuilder(CustomerSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getCustomerId'])
            ->addMethods(['setCustomerFormData'])
            ->getMock();
        $session->method('getCustomerId')->willReturn(7);

        $formKey = $this->createMock(FormKeyValidator::class);
        $formKey->method('validate')->willReturn(true);

        $placeholder = $this->createMock(PlaceholderEmail::class);
        $placeholder->method('isPlaceholder')->willReturnCallback(
            static fn (?string $email): bool => (string) $email === self::PLACEHOLDER
        );
        $placeholder->method('generate')->willReturnCallback(
            static fn (string $phone): string => $phone === '+201122334455' ? self::PLACEHOLDER : 'wrong'
        );

        $fieldErrors = $this->createMock(FieldErrors::class);
        $fieldErrors->expects($expectRefusal ? self::once() : self::never())->method('set');

        $redirect = $this->createMock(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        return new RevertClearedEmailToPlaceholder(
            $this->request,
            $formKey,
            $session,
            $repository,
            $placeholder,
            $fieldErrors,
            $this->createMock(MessageManager::class),
            $redirectFactory
        );
    }

    public function testClearingARealEmailRevertsToThePhonePlaceholderAndStillAsksForThePassword(): void
    {
        $this->post(['change_email' => '1', 'email' => '  ', 'current_password' => 'x']);
        $proceeded = false;

        $this->plugin('ezz@example.com', '+201122334455')->aroundExecute(
            $this->createMock(EditPost::class),
            function () use (&$proceeded) {
                $proceeded = true;
            }
        );

        self::assertTrue($proceeded);
        self::assertSame(self::PLACEHOLDER, $this->request->getParam('email'));
        // The form extractor reads getParams(); the user param must win there too.
        self::assertSame(self::PLACEHOLDER, $this->request->getParams()['email']);
        self::assertSame('1', $this->request->getParam('change_email'));
    }

    public function testClearingWhenThereIsNoRealEmailWithdrawsTheEmailChange(): void
    {
        $this->post(['change_email' => '1', 'email' => '']);

        $this->plugin(self::PLACEHOLDER, '+201122334455')->aroundExecute(
            $this->createMock(EditPost::class),
            static fn () => null
        );

        // Falsy for core, RejectTakenEmail and KeepSessionAfterEmailChange alike,
        // although the POST body still says 1.
        self::assertEmpty($this->request->getParam('change_email'));
    }

    public function testAnAccountWithNoPhoneIsRefusedOnTheFieldWithoutReachingCore(): void
    {
        $this->post(['change_email' => '1', 'email' => '']);

        $this->plugin('ezz@example.com', null, true)->aroundExecute(
            $this->createMock(EditPost::class),
            static function () {
                self::fail('core must not run');
            }
        );
    }

    public function testATypedEmailIsNotTouched(): void
    {
        $this->post(['change_email' => '1', 'email' => 'new@example.com']);

        $this->plugin('ezz@example.com', '+201122334455')->aroundExecute(
            $this->createMock(EditPost::class),
            static fn () => null
        );

        self::assertSame('new@example.com', $this->request->getParam('email'));
    }
}
