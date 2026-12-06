<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Setup\Patch\Data;

use Magento\Customer\Model\Config\Share as AccountShare;
use Magento\Customer\Model\Customer;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Validator\EmailAddress as EmailValidator;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail;

/**
 * Applies Model\AccountEmail's rule to the business accounts created before
 * it existed: a phone-created account that already filled in its business
 * email gets that address instead of `phone-…@phone.sparetrak.invalid`.
 *
 * WHY PLAIN UPDATES AND NOT THE CUSTOMER REPOSITORY
 * =================================================
 * Magento runs a data patch inside ONE database transaction. A repository
 * save opens a nested transaction of its own, and when any one of them fails
 * its rollback marks the outer transaction rollback-only — so catching the
 * error and carrying on still ends in "Rolled back transaction has not been
 * completed correctly" at the patch's commit, and nothing is applied. (The
 * first version of this patch did exactly that.)
 *
 * Only `customer_entity.email` changes, so this reads the candidates in one
 * query, decides in PHP with the same rules the storefront uses, and writes
 * one UPDATE per account that changes — no nested transactions, nothing that
 * can poison the patch's own. The rules:
 *
 *   - only a placeholder is replaced (PlaceholderEmail, per store);
 *   - the business email must be a valid address;
 *   - it must not belong to another account in the same sharing scope, nor
 *     be claimed by two candidates at once (the email/website unique key
 *     would refuse it — those accounts keep the placeholder, and their owners
 *     see the storefront's field error the next time they edit).
 *
 * The customer grid shows `email` from its own index, so that index is marked
 * invalid for cron (or `indexer:reindex customer_grid`) to rebuild.
 */
class AdoptBusinessEmails implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavConfig $eavConfig,
        private readonly PlaceholderEmail $placeholderEmail,
        private readonly EmailValidator $emailValidator,
        private readonly AccountShare $accountShare,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $attribute = $this->eavConfig->getAttribute(Customer::ENTITY, Attributes::BUSINESS_EMAIL);

        if (!$attribute || !$attribute->getId()) {
            return $this;
        }

        $connection = $this->moduleDataSetup->getConnection();
        $customerTable = $this->moduleDataSetup->getTable('customer_entity');

        $candidates = $connection->fetchAll(
            $connection->select()
                ->from(['ce' => $customerTable], ['entity_id', 'email', 'website_id', 'store_id'])
                ->join(
                    ['v' => $attribute->getBackendTable()],
                    'v.entity_id = ce.entity_id AND v.attribute_id = ' . (int) $attribute->getId(),
                    ['business_email' => 'v.value']
                )
                ->where('v.value IS NOT NULL')
                ->where("v.value <> ''")
        );

        $wanted = [];

        foreach ($candidates as $row) {
            $storeId = $row['store_id'] === null ? null : (int) $row['store_id'];
            $email = strtolower(trim((string) $row['business_email']));

            if ($this->placeholderEmail->isPlaceholder((string) $row['email'], $storeId)
                && $email !== ''
                && $this->emailValidator->isValid($email)
            ) {
                $wanted[(int) $row['entity_id']] = [
                    'email' => $email,
                    'scope' => $this->scope($row['website_id']),
                ];
            }
        }

        if ($wanted === []) {
            return $this;
        }

        $taken = [];
        $existing = $connection->fetchAll(
            $connection->select()
                ->from($customerTable, ['email', 'website_id'])
                ->where('email IN (?)', array_unique(array_column($wanted, 'email')))
        );

        foreach ($existing as $row) {
            $taken[$this->scope($row['website_id']) . '|' . strtolower((string) $row['email'])] = true;
        }

        $claims = [];
        foreach ($wanted as $target) {
            $key = $target['scope'] . '|' . $target['email'];
            $claims[$key] = ($claims[$key] ?? 0) + 1;
        }

        $changed = 0;

        foreach ($wanted as $customerId => $target) {
            $key = $target['scope'] . '|' . $target['email'];

            if (isset($taken[$key]) || $claims[$key] > 1) {
                continue;
            }

            $connection->update($customerTable, ['email' => $target['email']], ['entity_id = ?' => $customerId]);
            $changed++;
        }

        if ($changed > 0) {
            $this->indexerRegistry->get(Customer::CUSTOMER_GRID_INDEXER_ID)->invalidate();
        }

        return $this;
    }

    /**
     * Emails are unique per website, or across the whole install when
     * accounts are shared globally.
     */
    private function scope(mixed $websiteId): string
    {
        return $this->accountShare->isGlobalScope() ? 'global' : (string) (int) $websiteId;
    }
}
