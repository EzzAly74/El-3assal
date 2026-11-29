<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Application;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Application\Reviewer;

/**
 * POST-only: approving an application changes what the customer pays, so it
 * is not something a crawler, a prefetch or a pasted link may trigger. The
 * admin form key is validated by the backend router for every POST.
 */
class Approve extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::review';

    public function __construct(
        Context $context,
        private readonly Reviewer $reviewer,
        private readonly AuthSession $authSession,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $customerId = (int) $this->getRequest()->getParam('customer_id');

        try {
            if ($customerId <= 0) {
                throw new LocalizedException(__('No customer was selected.'));
            }

            $changed = $this->reviewer->approve($customerId, $this->adminUserId());

            if ($changed) {
                $this->messageManager->addSuccessMessage(
                    __('The business account is approved. Business prices apply from now on.')
                );
            } else {
                $this->messageManager->addNoticeMessage(__('This business account was already approved.'));
            }
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('That customer no longer exists.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(
                __('Something went wrong while approving the application. Check the error log.')
            );
        }

        return $this->redirectBack($customerId);
    }

    private function adminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user === null ? null : (int) $user->getId();
    }

    private function redirectBack(int $customerId): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultRedirectFactory->create();

        $referer = $this->_redirect->getRefererUrl();
        if ($referer !== '') {
            return $redirect->setUrl($referer);
        }

        return $customerId > 0
            ? $redirect->setPath('customer/index/edit', ['id' => $customerId])
            : $redirect->setPath('spartrak_b2b/application/index');
    }
}
