<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Spartrak\B2b\Model\AccountType;

/**
 * Tier membership: who is in which tier, and the writes that change it.
 *
 * The single-customer read runs on EVERY customer save, through
 * Spartrak_B2b's group derivation, so it is one statement against a primary
 * key — spartrak_b2b_tier_customer.customer_id IS the primary key, joined to
 * a table with a handful of rows.
 *
 * Everything the nightly recalculation needs is here in BULK form instead.
 * A cron that loads and saves ten thousand customers one at a time is a cron
 * that stops being run.
 */
class TierAssignment
{
    public const TABLE_TIER = 'spartrak_b2b_tier';

    public const TABLE_TIER_CUSTOMER = 'spartrak_b2b_tier_customer';

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * The customer group for this customer's tier, or null when they have no
     * tier, their tier is disabled, or it has not been provisioned yet.
     *
     * An inactive tier deliberately resolves to null rather than to its
     * still-existing group: disabling a tier has to stop it pricing
     * anything, and leaving members in its group would mean the switch did
     * nothing until somebody also moved everybody out.
     */
    public function groupIdFor(int $customerId, string $accountType): ?int
    {
        if ($customerId <= 0 || !AccountType::isB2b($accountType)) {
            return null;
        }

        $map = $this->groupMapFor([$customerId]);

        return $map[$customerId][$accountType] ?? null;
    }

    /**
     * The same answer for many customers, in one query — what
     * TierGroupResolver::prime() uses so a bulk group sync costs one
     * statement rather than one per customer.
     *
     * @param int[] $customerIds
     * @return array<int, array<string, int|null>> customer id => audience => group id
     */
    public function groupMapFor(array $customerIds): array
    {
        $customerIds = $this->cleanIds($customerIds);

        if ($customerIds === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select()
            ->from(
                ['tc' => $this->table(self::TABLE_TIER_CUSTOMER)],
                ['customer_id']
            )
            ->join(
                ['t' => $this->table(self::TABLE_TIER)],
                't.tier_id = tc.tier_id',
                ['group_company_id', 'group_distributor_id']
            )
            ->where('tc.customer_id IN (?)', $customerIds, \Zend_Db::INT_TYPE)
            ->where('t.is_active = ?', 1);

        $map = [];

        foreach ($connection->fetchAll($select) as $row) {
            $map[(int) $row['customer_id']] = [
                AccountType::COMPANY => $this->idOrNull($row['group_company_id']),
                AccountType::DISTRIBUTOR => $this->idOrNull($row['group_distributor_id']),
            ];
        }

        return $map;
    }

    /**
     * Which tier each of these customers is in — for the assignment grid's
     * Tier column, one query per page of rows.
     *
     * @param int[] $customerIds
     * @return array<int, int> customer id => tier id
     */
    public function tierIdsFor(array $customerIds): array
    {
        $customerIds = $this->cleanIds($customerIds);

        if ($customerIds === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();

        $rows = $connection->fetchPairs(
            $connection->select()
                ->from($this->table(self::TABLE_TIER_CUSTOMER), ['customer_id', 'tier_id'])
                ->where('customer_id IN (?)', $customerIds, \Zend_Db::INT_TYPE)
        );

        $map = [];
        foreach ($rows as $customerId => $tierId) {
            $map[(int) $customerId] = (int) $tierId;
        }

        return $map;
    }

    /**
     * Every assignment there is, for the recalculation to diff against.
     *
     * @return array<int, array{tier_id: int, is_manual: bool}>
     */
    public function all(): array
    {
        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select()->from(
            $this->table(self::TABLE_TIER_CUSTOMER),
            ['customer_id', 'tier_id', 'is_manual']
        );

        $assignments = [];

        foreach ($connection->fetchAll($select) as $row) {
            $assignments[(int) $row['customer_id']] = [
                'tier_id' => (int) $row['tier_id'],
                'is_manual' => (bool) $row['is_manual'],
            ];
        }

        return $assignments;
    }

    /**
     * Put these customers in this tier.
     *
     * insertOnDuplicate because customer_id is the primary key: a customer
     * already in another tier MOVES rather than ending up in two, which the
     * key would refuse anyway. The caller decides whether overwriting a
     * manual assignment is allowed — the recalculation filters those out
     * first, an admin's own action does not.
     *
     * @param int[] $customerIds
     */
    public function assign(int $tierId, array $customerIds, bool $isManual, ?int $adminUserId): void
    {
        $customerIds = $this->cleanIds($customerIds);

        if ($tierId <= 0 || $customerIds === []) {
            return;
        }

        $now = $this->dateTime->gmtDate();
        $rows = [];

        foreach ($customerIds as $customerId) {
            $rows[] = [
                'customer_id' => $customerId,
                'tier_id' => $tierId,
                'is_manual' => $isManual ? 1 : 0,
                'assigned_at' => $now,
                'assigned_by' => $isManual ? $adminUserId : null,
            ];
        }

        $this->resourceConnection->getConnection()->insertOnDuplicate(
            $this->table(self::TABLE_TIER_CUSTOMER),
            $rows,
            ['tier_id', 'is_manual', 'assigned_at', 'assigned_by']
        );
    }

    /**
     * @param int[] $customerIds
     */
    public function unassign(array $customerIds): void
    {
        $customerIds = $this->cleanIds($customerIds);

        if ($customerIds === []) {
            return;
        }

        $this->resourceConnection->getConnection()->delete(
            $this->table(self::TABLE_TIER_CUSTOMER),
            ['customer_id IN (?)' => $customerIds]
        );
    }

    /**
     * @param int[] $ids
     * @return int[]
     */
    private function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    private function idOrNull(mixed $value): ?int
    {
        return $value === null || (int) $value === 0 ? null : (int) $value;
    }

    private function table(string $name): string
    {
        return $this->resourceConnection->getTableName($name);
    }
}
