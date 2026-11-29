<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Controller\Adminhtml\Tier;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2bPricing\Model\Tier\Recalculator;

/**
 * Re-sorts business customers into their automatic tiers on demand, instead
 * of waiting for tonight's cron.
 *
 * It is the same service the cron runs, so an admin testing a new band sees
 * exactly what the nightly run will do — not an approximation of it.
 *
 * Synchronous, deliberately. The run is a handful of set-based queries even
 * on a large shop (see Model\Tier\Recalculator), and an admin who presses
 * Recalculate wants to be told what happened, not that a message has been
 * queued.
 *
 * WHY GET IS ACCEPTABLE HERE, WHEN Save AND Delete ARE POST-ONLY
 * ==============================================================
 * Those two write something an attacker could choose; this one recomputes
 * from data that is already there, so running it twice is the same as
 * running it once and running it unexpectedly changes nothing a scheduled
 * run would not have changed tonight anyway. It is still behind the admin
 * URL secret key, which is Magento's CSRF defence for exactly this shape —
 * the same one core's Cache\FlushSystem relies on. A ui_component listing
 * button cannot post without a bespoke JS component, and that component
 * would be the only thing in this module defending against a risk that is
 * not here.
 */
class Recalculate extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2bPricing::tiers';

    public function __construct(
        Context $context,
        private readonly Recalculator $recalculator,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        try {
            $summary = $this->recalculator->run();

            if ($summary->wasSkipped()) {
                $this->messageManager->addWarningMessage($summary->describe());
            } else {
                $this->messageManager->addSuccessMessage($summary->describe());
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->critical($exception);
            $this->messageManager->addErrorMessage(
                __('The recalculation failed. Check the error log.')
            );
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
