<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Model;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

/**
 * Makes the customer's OWN session see a group change at once.
 *
 * Cancelling a business account moves the customer to the retail group on the
 * customer record (Spartrak_B2b). Two copies of the old group would survive
 * that save and keep business prices on screen:
 *
 *   the session   Customer\Model\Session caches customer_group_id, and the
 *                 HTTP context — which picks the page-cache entry and the
 *                 price index row — is built from it on every request
 *   the cart      the active quote stores its own customer_group_id, which
 *                 every line's price is calculated with
 *
 * Both are corrected here, for the customer making the request; the cart is
 * re-totalled so its prices are the retail ones before the next page loads.
 */
class GroupChangeSync
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    public function apply(CustomerInterface $customer): void
    {
        $groupId = (int) $customer->getGroupId();

        $this->customerSession->setCustomerGroupId($groupId);

        try {
            $quote = $this->cartRepository->getActiveForCustomer((int) $customer->getId());
        } catch (NoSuchEntityException) {
            return;
        }

        // The repository promises CartInterface; re-totalling is Quote's.
        if (!$quote instanceof Quote || (int) $quote->getCustomerGroupId() === $groupId) {
            return;
        }

        try {
            $quote->setCustomerGroupId($groupId);

            // The items' products were priced for the OLD group when the quote
            // loaded. Handing each item its product again stamps the new group
            // on it (Quote\Item::setProduct) and fires the event that prices
            // products per group (Spartrak_B2bPricing's ProjectQuoteItemPrice),
            // so the re-total below uses retail prices rather than the old
            // business ones.
            foreach ($quote->getAllItems() as $item) {
                $product = $item->getProduct();
                if ($product !== null) {
                    $item->setProduct($product);
                }
            }

            $quote->setTotalsCollectedFlag(false);
            $quote->collectTotals();
            $this->cartRepository->save($quote);
        } catch (\Exception $e) {
            // The cart re-prices itself on its next load in any case; a failure
            // here must not undo a cancellation that already succeeded.
            $this->logger->warning(
                'Spartrak_B2bStorefront: the cart of customer ' . $customer->getId() . ' was not re-priced',
                ['exception' => $e]
            );
        }
    }
}
