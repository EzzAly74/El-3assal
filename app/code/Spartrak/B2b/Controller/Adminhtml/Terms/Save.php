<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Terms;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Terms\TermsRepository;

/**
 * Saves both account types' terms from the editor form.
 *
 * The HTML is stored as the editor produced it. Admin input is trusted to the
 * same degree as any other admin content, but it is still never printed raw:
 * the storefront escapes it against an allow-list of tags (see the wizard's
 * terms template), so a pasted <script> or inline handler renders inert.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::terms';

    /** mediumtext holds 16 MB; terms longer than this are a paste accident. */
    private const MAX_LENGTH = 200000;

    public function __construct(
        Context $context,
        private readonly TermsRepository $termsRepository,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/');
        $post = $this->getRequest()->getPostValue();

        if (!is_array($post)) {
            return $redirect;
        }

        try {
            foreach (AccountType::all() as $accountType) {
                $this->termsRepository->save(
                    $accountType,
                    $this->content($post[$accountType . '_content_en'] ?? ''),
                    $this->content($post[$accountType . '_content_ar'] ?? '')
                );
            }

            $this->messageManager->addSuccessMessage(__('The terms and conditions were saved.'));
        } catch (\Exception $e) {
            $this->logger->error('Spartrak_B2b: terms could not be saved', ['exception' => $e]);
            $this->messageManager->addErrorMessage(__('The terms and conditions could not be saved.'));
        }

        return $redirect;
    }

    private function content(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, self::MAX_LENGTH) : '';
    }
}
