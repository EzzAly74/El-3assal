<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Observer;

use Magento\Customer\Model\Customer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Group\GroupResolver;

/**
 * Forces a B2B customer into the group their type, status and tier derive,
 * on every save, from every path.
 *
 * WHY AN OBSERVER AND NOT A PLUGIN ON CustomerRepositoryInterface::save
 * =====================================================================
 * A repository plugin would miss the model path — $customer->save() on
 * Magento\Customer\Model\Customer, which plenty of core and third-party code
 * still uses. `customer_save_before` catches BOTH: the repository builds a
 * customer model and saves it through the resource, so the event fires there
 * too (verified: CustomerRepository::save() → $customerModel->save() →
 * AbstractModel::beforeSave() → dispatch('customer_save_before')).
 *
 * One hook, every path, no way for a customer to end up in a group their
 * approval status does not justify.
 *
 * WHY IT IS SAFE TO RUN ON PARTIAL SAVES
 * ======================================
 * Code that saves a customer model carrying only a couple of fields leaves
 * b2b_account_type unset, GroupResolver reads that as "retail" and returns
 * null, and the group is left untouched. The failure direction is therefore
 * "a B2B customer keeps the group they already had", never "a B2B customer is
 * silently demoted" — which is the only direction worth being wrong in.
 */
class DeriveCustomerGroup implements ObserverInterface
{
    public function __construct(
        private readonly GroupResolver $groupResolver,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getDataObject();
        if (!$customer instanceof Customer) {
            return;
        }

        $accountType = $this->stringOrNull($customer->getData(Attributes::ACCOUNT_TYPE));
        if ($accountType === null) {
            $this->applyRetailFallback($customer);

            return;
        }

        try {
            $groupId = $this->groupResolver->resolve(
                $accountType,
                $this->stringOrNull($customer->getData(Attributes::STATUS)),
                $customer->getId() === null ? null : (int) $customer->getId(),
                $customer->getStoreId() === null ? null : (int) $customer->getStoreId()
            );
        } catch (LocalizedException $e) {
            // Never block a customer save because the group could not be
            // derived: the account itself still has to be storable. The
            // mismatch is logged and corrected on the next save, or by the
            // admin's own approval action.
            $this->logger->error(
                'Spartrak_B2b: could not derive the customer group for customer '
                . var_export($customer->getId(), true),
                ['exception' => $e]
            );

            return;
        }

        if ($groupId !== null && (int) $customer->getGroupId() !== $groupId) {
            $customer->setGroupId($groupId);
        }
    }

    /**
     * A record that CARRIES an empty account type — the key is present, the
     * value is blank — had its type cleared: a cancelled business account
     * (Application\Cancellation) or an admin emptying the field. That is the
     * only case GroupResolver::retailFallback() is asked about.
     *
     * A record that does not carry the key at all is a partial save, and the
     * rule in the class header still holds for it: it is left alone, so the
     * failure direction stays "keeps the group they had".
     */
    private function applyRetailFallback(Customer $customer): void
    {
        if (!$customer->hasData(Attributes::ACCOUNT_TYPE)) {
            return;
        }

        $currentGroupId = $customer->getGroupId() === null ? null : (int) $customer->getGroupId();

        try {
            $groupId = $this->groupResolver->retailFallback(
                $currentGroupId,
                $customer->getStoreId() === null ? null : (int) $customer->getStoreId()
            );
        } catch (LocalizedException $e) {
            $this->logger->error(
                'Spartrak_B2b: could not check the group of customer ' . var_export($customer->getId(), true),
                ['exception' => $e]
            );

            return;
        }

        if ($groupId !== null && $currentGroupId !== $groupId) {
            $customer->setGroupId($groupId);
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
