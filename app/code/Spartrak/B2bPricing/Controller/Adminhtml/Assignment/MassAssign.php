<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Controller\Adminhtml\Assignment;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2bPricing\Model\ResourceModel\Assignment\Grid\CollectionFactory;
use Spartrak\B2bPricing\Model\Tier\Membership;
use Spartrak\B2bPricing\Ui\Component\MassAction\Tier\Options;
use Magento\Ui\Component\MassAction\Filter;

/**
 * Puts the selected customers in a tier, or takes them out of one.
 *
 * The whole operation is two bulk statements plus a group sync, so "select
 * all 400 matching this filter" is as cheap as selecting four — which is the
 * reason the screen is a grid mass action rather than a form.
 *
 * Both outcomes report how many customers actually changed CUSTOMER GROUP,
 * not how many rows were written: re-assigning somebody to the tier they are
 * already in is a legitimate thing for an admin to do by accident, and
 * saying "0 moved" is more honest than claiming work.
 */
class MassAssign extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2bPricing::assignments';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly Membership $membership,
        private readonly AuthSession $authSession,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultRedirectFactory->create();

        try {
            $collection = $this->filter->getCollection($this->collectionFactory->create());
            $customerIds = array_map('intval', $collection->getAllIds());

            if ($customerIds === []) {
                $this->messageManager->addNoticeMessage(__('No customers were selected.'));

                return $redirect->setPath('*/*/');
            }

            $tierId = (int) $this->getRequest()->getParam('tier_id');

            if ($tierId === Options::REMOVE_VALUE) {
                $moved = $this->membership->remove($customerIds);
                $this->messageManager->addSuccessMessage(
                    __('%1 customer(s) taken out of their tier; %2 changed customer group.', count($customerIds), $moved)
                );

                return $redirect->setPath('*/*/');
            }

            $moved = $this->membership->assign($tierId, $customerIds, $this->adminUserId());
            $this->messageManager->addSuccessMessage(
                __('%1 customer(s) assigned; %2 changed customer group.', count($customerIds), $moved)
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->critical($exception);
            $this->messageManager->addErrorMessage(
                __('Something went wrong while changing tiers. Check the error log.')
            );
        }

        return $redirect->setPath('*/*/');
    }

    private function adminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user === null ? null : (int) $user->getId();
    }
}
