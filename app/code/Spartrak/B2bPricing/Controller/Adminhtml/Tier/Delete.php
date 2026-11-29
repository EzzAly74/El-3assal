<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Controller\Adminhtml\Tier;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

use Spartrak\B2bPricing\Model\TierRepository;

/**
 * Deletes a tier, its two customer groups, and its membership rows.
 *
 * The members themselves survive: TierRepository::delete moves them back to
 * the base B2B group for their own audience before the groups go, so losing
 * a tier costs a distributor their tier discount and nothing else.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2bPricing::tiers';

    public function __construct(
        Context $context,
        private readonly TierRepository $tierRepository
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $tierId = (int) $this->getRequest()->getParam('tier_id');

        if ($tierId <= 0) {
            $this->messageManager->addErrorMessage(__('No tier was selected.'));

            return $redirect->setPath('*/*/');
        }

        try {
            $this->tierRepository->deleteById($tierId);
            $this->messageManager->addSuccessMessage(
                __('The tier has been deleted. Its customers are back on the standard business prices.')
            );
        } catch (NoSuchEntityException $exception) {
            $this->messageManager->addErrorMessage(__('That tier no longer exists.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage(
                $exception,
                __('Something went wrong while deleting the tier.')
            );
        }

        return $redirect->setPath('*/*/');
    }
}
