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
 * "Reject" on the review page: the application is refused for good, with a
 * required reason that is saved and emailed (Reviewer::decline()). Distinct
 * from "Request changes" (Reject.php), which sends it back to be edited.
 */
class Decline extends Action implements HttpPostActionInterface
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
        $redirect = $this->resultRedirectFactory->create();

        try {
            if ($customerId <= 0) {
                throw new LocalizedException(__('No customer was selected.'));
            }

            $user = $this->authSession->getUser();
            $changed = $this->reviewer->decline(
                $customerId,
                (string) $this->getRequest()->getParam('decline_reason', ''),
                $user === null ? null : (int) $user->getId()
            );

            if ($changed) {
                $this->messageManager->addSuccessMessage(
                    __('The application is rejected and the customer has been emailed the reason.')
                );
            } else {
                $this->messageManager->addNoticeMessage(__('This application was already rejected.'));
            }

            return $redirect->setPath('spartrak_b2b/application/index');
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That customer no longer exists.'));

            return $redirect->setPath('spartrak_b2b/application/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(
                __('Something went wrong while rejecting the application. Check the error log.')
            );
        }

        return $redirect->setPath('spartrak_b2b/application/review', ['id' => $customerId]);
    }
}
