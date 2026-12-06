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
 * Rejecting always carries a reason: it is written to the customer record and
 * quoted in the notice the applicant receives, so "we were not able to
 * approve you" is never the whole message. Reviewer enforces that; this
 * controller only passes the text through.
 */
class Reject extends Action implements HttpPostActionInterface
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

            $changed = $this->reviewer->reject(
                $customerId,
                (string) $this->getRequest()->getParam('reason', ''),
                $this->adminUserId(),
                $this->notes('field_notes'),
                $this->notes('document_notes')
            );

            if ($changed) {
                $this->messageManager->addSuccessMessage(
                    __('The application is sent back to the applicant with your notes. They have been emailed.')
                );
            } else {
                $this->messageManager->addNoticeMessage(__('This application is already waiting for changes from the applicant.'));
            }
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('That customer no longer exists.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(
                __('Something went wrong while rejecting the application. Check the error log.')
            );
        }

        return $this->redirectBack($customerId);
    }

    /**
     * The review page's per-field / per-document notes (`field_notes[code]`).
     * Anything that is not a flat string map is ignored rather than trusted;
     * ReviewFlags drops empty notes and bounds the rest.
     *
     * @return array<string, string>
     */
    private function notes(string $param): array
    {
        $raw = $this->getRequest()->getParam($param);

        if (!is_array($raw)) {
            return [];
        }

        $notes = [];

        foreach ($raw as $code => $message) {
            if (is_string($code) && is_scalar($message)) {
                $notes[$code] = (string) $message;
            }
        }

        return $notes;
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
