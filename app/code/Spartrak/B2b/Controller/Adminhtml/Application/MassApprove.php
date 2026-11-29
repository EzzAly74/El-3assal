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
use Magento\Ui\Component\MassAction\Filter;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Application\Reviewer;
use Spartrak\B2b\Model\ResourceModel\Application\Grid\CollectionFactory;

/**
 * Approve every selected application.
 *
 * THERE IS NO MASS REJECT, ON PURPOSE. A rejection carries a reason that is
 * written to the record and sent to the applicant; one reason pasted across
 * twenty different companies is worse than no reason at all, and it is the
 * kind of message a business reads once and never writes back after.
 *
 * Each row is approved on its own and a failure is counted, not thrown: one
 * customer with a broken record must not abandon the other nineteen
 * half-way through.
 */
class MassApprove extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::review';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly Reviewer $reviewer,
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
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            return $redirect->setPath('spartrak_b2b/application/index');
        }

        $adminUserId = $this->adminUserId();
        $approved = 0;
        $unchanged = 0;
        $failed = 0;

        foreach ($collection->getAllIds() as $customerId) {
            try {
                if ($this->reviewer->approve((int) $customerId, $adminUserId)) {
                    $approved++;
                } else {
                    $unchanged++;
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->logger->error(
                    'Spartrak_B2b: mass approve failed for customer ' . $customerId,
                    ['exception' => $e]
                );
            }
        }

        if ($approved > 0) {
            $this->messageManager->addSuccessMessage(__('%1 business account(s) approved.', $approved));
        }
        if ($unchanged > 0) {
            $this->messageManager->addNoticeMessage(__('%1 were already approved.', $unchanged));
        }
        if ($failed > 0) {
            $this->messageManager->addErrorMessage(
                __('%1 could not be approved. Check the error log for which and why.', $failed)
            );
        }
        if ($approved === 0 && $unchanged === 0 && $failed === 0) {
            $this->messageManager->addNoticeMessage(__('No applications were selected.'));
        }

        return $redirect->setPath('spartrak_b2b/application/index');
    }

    private function adminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user === null ? null : (int) $user->getId();
    }
}
