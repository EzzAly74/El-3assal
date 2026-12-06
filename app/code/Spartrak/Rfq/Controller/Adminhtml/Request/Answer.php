<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\Admin\Negotiation;
use Spartrak\Rfq\Model\RequestRepository;

/**
 * Answers «اطلب سعر أفضل» with a coupon or a kept price (Model\Admin\Negotiation).
 */
class Answer extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Rfq::negotiate';

    public function __construct(
        Context $context,
        private readonly RequestRepository $repository,
        private readonly Negotiation $negotiation,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $requestId = (int) $this->getRequest()->getParam('id');

        try {
            $this->negotiation->answer(
                $this->repository->get($requestId),
                (string) $this->getRequest()->getParam('outcome', ''),
                (string) $this->getRequest()->getParam('message', ''),
                (float) $this->getRequest()->getParam('coupon_percent', 0),
                (string) $this->getRequest()->getParam('coupon_expires_at', '')
            );

            $this->messageManager->addSuccessMessage(__('The answer is sent to the customer.'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('This quotation no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('spartrak_rfq/request/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(__('Something went wrong while answering. Check the error log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('spartrak_rfq/request/edit', ['id' => $requestId]);
    }
}
