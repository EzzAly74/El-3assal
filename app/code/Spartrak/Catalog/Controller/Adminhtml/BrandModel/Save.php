<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Controller\Adminhtml\BrandModel;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Api\BrandModelLinksInterface;

/**
 * Saves one brand's model list.
 *
 * POST only (HttpPostActionInterface), so Magento enforces the form key — the
 * CSRF protection CLAUDE.md section 17 asks for. Every id is re-checked against
 * its attribute by BrandModelLinksInterface::replace(); the form's own option
 * list is a convenience, not a control.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Catalog::brand_models';

    public function __construct(
        Context $context,
        private readonly BrandModelLinksInterface $links
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $brandId = (int) $this->getRequest()->getParam('brand_option_id');
        $modelIds = $this->getRequest()->getParam('model_option_ids', []);

        if ($brandId <= 0) {
            return $redirect->setPath('*/*/');
        }

        try {
            $this->links->replace([$brandId => is_array($modelIds) ? array_map('intval', $modelIds) : []]);
            $this->messageManager->addSuccessMessage(__('The brand\'s models have been saved.'));

            if ($this->getRequest()->getParam('back')) {
                return $redirect->setPath('*/*/edit', ['brand' => $brandId]);
            }

            return $redirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage($exception, __('The brand\'s models could not be saved.'));
        }

        return $redirect->setPath('*/*/edit', ['brand' => $brandId]);
    }
}
