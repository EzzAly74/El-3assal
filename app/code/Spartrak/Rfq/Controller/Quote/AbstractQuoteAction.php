<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Controller\AbstractAction;
use Spartrak\Rfq\Model\Access;
use Spartrak\Rfq\Model\CustomerActions;
use Spartrak\Rfq\Model\Request;
use Spartrak\Rfq\Model\RequestRepository;

/**
 * A POST on one quotation (accept, decline, better price, coupon): the
 * owner is checked, the move is CustomerActions', and an error comes back to
 * the quotation page as a message. The form key is checked by Magento's CSRF
 * validator before execute() runs.
 */
abstract class AbstractQuoteAction extends AbstractAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        Access $access,
        protected readonly RequestRepository $repository,
        protected readonly CustomerActions $actions,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $access);
    }

    public function execute(): Redirect
    {
        $refused = $this->refuse();

        if ($refused !== null) {
            return $refused;
        }

        $requestId = (int) $this->getRequest()->getParam('id');

        try {
            return $this->act($this->repository->getForCustomer($requestId, $this->customerId()));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            return $this->resultRedirectFactory->create()->setPath('rfq/quote');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(__('Something went wrong. Please try again.'));
        }

        return $this->toQuote($requestId);
    }

    /**
     * @throws LocalizedException
     */
    abstract protected function act(Request $request): Redirect;
}
