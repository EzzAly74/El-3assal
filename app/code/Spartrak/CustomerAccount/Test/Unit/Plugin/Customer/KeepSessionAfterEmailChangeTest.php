<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Test\Unit\Plugin\Customer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Controller\Account\EditPost;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Customer\Model\ResourceModel\Visitor as VisitorResource;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Customer\Model\Visitor;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Session\SessionManager;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Spartrak\CustomerAccount\Plugin\Customer\KeepSessionAfterEmailChange;

/**
 * The failed-change repair must survive Visitor::saveByRequest(), which saves
 * the Visitor model's OWN data later in the same request — so the model (a
 * real one here, not a mock) and the session copy must carry the new value.
 *
 * @covers \Spartrak\CustomerAccount\Plugin\Customer\KeepSessionAfterEmailChange
 */
class KeepSessionAfterEmailChangeTest extends TestCase
{
    private const LOGIN_TIME = '2026-10-19 09:00:00';
    private const CUTOFF = 1760868000;

    public function testAFailedChangeLeavesThisBrowsersVisitorPastTheCutoffInMemoryToo(): void
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('isPost')->willReturn(true);
        $request->method('getParam')->willReturnMap([
            ['change_email', null, '1'],
            ['change_password', null, null],
        ]);

        $session = $this->createMock(CustomerSession::class);
        $session->method('getCustomerId')->willReturn(7);
        // Still signed in after core: the save failed.
        $session->method('isLoggedIn')->willReturn(true);

        $customer = $this->createMock(CustomerInterface::class);
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->method('getById')->willReturn($customer);

        // None before core ran, one stamped by core during it.
        $customerResource = $this->createMock(CustomerResource::class);
        $customerResource->method('findSessionCutOff')->willReturnOnConsecutiveCalls(null, self::CUTOFF, self::CUTOFF);

        /** @var Visitor $visitor the real model, built as the session left it */
        $visitor = (new ObjectManager($this))->getObject(Visitor::class);
        $visitor->setId(55);
        $visitor->setCreatedAt(self::LOGIN_TIME);

        $visitorResource = $this->createMock(VisitorResource::class);
        $visitorResource->expects(self::once())->method('updateCreatedAt')->with(55, self::CUTOFF + 1);

        $stored = ['visitor_id' => 55, 'created_at' => self::LOGIN_TIME];
        $visitorSession = $this->getMockBuilder(SessionManager::class)
            ->disableOriginalConstructor()
            ->addMethods(['getVisitorData', 'setVisitorData'])
            ->getMock();
        $visitorSession->method('getVisitorData')->willReturnCallback(static function () use (&$stored) {
            return $stored;
        });
        $visitorSession->method('setVisitorData')->willReturnCallback(static function (array $data) use (&$stored) {
            $stored = $data;
        });

        $dateTime = new DateTime();
        $plugin = new KeepSessionAfterEmailChange(
            $request,
            $session,
            $repository,
            $this->createMock(AuthenticationInterface::class),
            $visitor,
            $visitorResource,
            $customerResource,
            $visitorSession,
            $dateTime
        );

        $subject = $this->createMock(EditPost::class);
        $plugin->beforeExecute($subject);
        $plugin->afterExecute($subject, $this->createMock(Redirect::class));

        $expected = $dateTime->formatDate(self::CUTOFF + 1);
        self::assertSame($expected, $visitor->getCreatedAt(), 'postdispatch would write the login time back');
        self::assertSame($expected, $stored['created_at'], 'the next request rebuilds the model from this');
    }
}
