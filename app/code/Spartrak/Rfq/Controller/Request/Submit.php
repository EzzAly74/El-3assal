<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Request;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Controller\AbstractAction;
use Spartrak\Rfq\Model\Access;
use Spartrak\Rfq\Model\CustomerActions;
use Spartrak\Rfq\Model\Storefront\Flash;

/**
 * «ابعت الطلب» (A2 → A3). Back to the form either way: with the one-time
 * «تم إرسال طلبك» dialog, or with the error and the note kept. The form key is
 * checked by Magento's CSRF validator for every frontend POST.
 */
class Submit extends AbstractAction implements HttpPostActionInterface
{
    public const FILE_FIELD = 'rfq_file';

    public function __construct(
        Context $context,
        Access $access,
        private readonly CustomerActions $actions,
        private readonly StoreManagerInterface $storeManager,
        private readonly Flash $flash,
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

        $note = (string) $this->getRequest()->getParam('note', '');

        try {
            $request = $this->actions->submit(
                $this->customerId(),
                (int) $this->storeManager->getStore()->getId(),
                self::FILE_FIELD,
                $note
            );
            $this->flash->remember(Flash::SENT, $request->getIncrementId());
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->flash->remember(Flash::NOTE, mb_substr($note, 0, 2000));
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(__('Your request could not be sent. Please try again.'));
            $this->flash->remember(Flash::NOTE, mb_substr($note, 0, 2000));
        }

        return $this->resultRedirectFactory->create()->setPath('rfq/request/create');
    }
}
