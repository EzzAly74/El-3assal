<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document\Storage;

/**
 * "الغي حساب الأعمال" — the customer turns their business account back into
 * an ordinary one (Figma 1605:110184 → 1605:111295).
 *
 * What the confirm dialog promises, and where each promise is kept:
 *
 *   "هتفقد أسعار الشركات"            the account type is cleared, and
 *                                    GroupResolver::retailFallback() moves
 *                                    the customer out of the B2B group on
 *                                    this same save
 *   "عروض الأسعار … هتتلغي"          `spartrak_b2b_account_cancel_before`,
 *                                    dispatched while the account is still a
 *                                    business account, for the quotations
 *                                    module (Phase 4) to cancel open quotes
 *   "بيانات نشاطك والمستندات"         every application attribute is emptied,
 *                                    the files and their rows are deleted,
 *                                    with the history and the review flags
 *   "طلباتك وعناوينك ومفضلاتك هتفضل"  nothing here touches orders, addresses
 *                                    or the wishlist; invoices belong to the
 *                                    orders, so they stay too
 *
 * The 3b frame shows the not-joined state afterwards, so nothing marks the
 * customer as "used to be a business": they can apply again from scratch.
 *
 * Only an approved account can be cancelled. That is the only state Figma
 * draws the action in; a pending or rejected application has no business
 * prices to give up, and withdrawing one is not designed.
 */
class Cancellation
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly Storage $storage,
        private readonly History $history,
        private readonly ReviewFlags $reviewFlags,
        private readonly ManagerInterface $eventManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function cancel(CustomerInterface $customer): CustomerInterface
    {
        if (!$this->accountReader->isApplicant($customer)
            || $this->accountReader->status($customer) !== ApplicationStatus::APPROVED
        ) {
            throw new LocalizedException(__('Only an active business account can be cancelled.'));
        }

        $customerId = (int) $customer->getId();
        $accountType = (string) $this->accountReader->accountType($customer);

        $this->eventManager->dispatch(
            'spartrak_b2b_account_cancel_before',
            ['customer' => $customer, 'account_type' => $accountType]
        );

        // An empty string, not null: the save must CARRY the cleared type so
        // DeriveCustomerGroup knows it was cleared rather than left out of a
        // partial save (see its applyRetailFallback()). Every attribute here
        // reads '' as "no value" (AccountReader), and the EAV save deletes the
        // stored value.
        foreach (Attributes::application() as $code) {
            $customer->setCustomAttribute($code, '');
        }

        $saved = $this->customerRepository->save($customer);

        // After the save, so a failed save leaves the application whole. A
        // file that cannot be deleted is logged, not fatal: the account is
        // already a retail account, and that is what the customer asked for.
        foreach ($this->storage->forCustomer($customerId) as $document) {
            try {
                $this->storage->delete($document);
            } catch (\Exception $e) {
                $this->logger->error(
                    'Spartrak_B2b: a document of cancelled business account ' . $customerId . ' was not deleted',
                    ['exception' => $e]
                );
            }
        }

        $this->storage->removeCustomerDirectory($customerId);
        $this->reviewFlags->clear($customerId);
        $this->history->clear($customerId);

        $this->eventManager->dispatch(
            'spartrak_b2b_account_cancelled',
            ['customer' => $saved, 'account_type' => $accountType]
        );

        return $saved;
    }
}
