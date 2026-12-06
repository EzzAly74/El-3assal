<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\Access;
use Spartrak\Rfq\Model\CustomerActions;
use Spartrak\Rfq\Model\Request;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\Storefront\Flash;

/**
 * «قبول عرض السعر» (B3): the available parts go to the cart, the cart opens
 * with the C1 alert. etc/frontend/sections.xml refreshes the mini cart.
 */
class Accept extends AbstractQuoteAction
{
    public function __construct(
        Context $context,
        Access $access,
        RequestRepository $repository,
        CustomerActions $actions,
        LoggerInterface $logger,
        private readonly CheckoutSession $checkoutSession,
        private readonly Flash $flash
    ) {
        parent::__construct($context, $access, $repository, $actions, $logger);
    }

    protected function act(Request $request): Redirect
    {
        $cart = $this->checkoutSession->getQuote();
        $skipped = $this->actions->accept($request, $cart);

        // Some parts went in, some could not (stock, catalogue): say which.
        if ($skipped !== []) {
            $this->messageManager->addWarningMessage(
                __('These parts could not be added to your cart: %1', implode('; ', $skipped))
            );
        }

        if ((int) $this->checkoutSession->getQuoteId() !== (int) $cart->getId()) {
            $this->checkoutSession->setQuoteId((int) $cart->getId());
        }

        $this->flash->remember(Flash::ACCEPTED, $request->getIncrementId());

        return $this->resultRedirectFactory->create()->setPath('checkout/cart');
    }
}
