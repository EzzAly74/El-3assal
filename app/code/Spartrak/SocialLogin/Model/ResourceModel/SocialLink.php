<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * spartrak_customer_social_link: which customer an external identity signs in as.
 */
class SocialLink extends AbstractDb
{
    public const TABLE = 'spartrak_customer_social_link';

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'link_id');
    }

    public function findCustomerId(string $provider, string $subject): ?int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['customer_id'])
            ->where('provider = ?', $provider)
            ->where('subject = ?', $subject)
            ->limit(1);

        $customerId = $connection->fetchOne($select);

        return $customerId !== false ? (int) $customerId : null;
    }

    /**
     * Idempotent: linking the same identity to the same customer twice is a
     * no-op, and the unique (provider, subject) key stops one identity being
     * linked to two customers.
     */
    public function link(int $customerId, string $provider, string $subject, string $email): void
    {
        $this->getConnection()->insertOnDuplicate(
            $this->getMainTable(),
            [
                'customer_id' => $customerId,
                'provider' => $provider,
                'subject' => $subject,
                'email' => $email !== '' ? $email : null,
            ],
            ['email']
        );
    }
}
