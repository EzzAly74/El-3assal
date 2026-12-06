<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Request extends AbstractDb
{
    public const TABLE = 'spartrak_rfq_request';

    /**
     * The number the customer and the sales team quote to each other
     * ("طلب رقم Q-1048"): derived from the id once, on the first save, so it
     * is unique by construction and never reused.
     */
    private const INCREMENT_OFFSET = 1000;

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * @inheritDoc
     */
    protected function _afterSave(AbstractModel $object)
    {
        if ((string) $object->getData('increment_id') === '' && $object->getId()) {
            $incrementId = 'Q-' . (self::INCREMENT_OFFSET + (int) $object->getId());
            $this->getConnection()->update(
                $this->getMainTable(),
                ['increment_id' => $incrementId],
                ['entity_id = ?' => (int) $object->getId()]
            );
            $object->setData('increment_id', $incrementId);
        }

        return parent::_afterSave($object);
    }

    /**
     * The customer a negotiation coupon's cart rule was issued to, or null
     * when the rule is not a quotation's.
     */
    public function customerForCouponRule(int $ruleId): ?int
    {
        $connection = $this->getConnection();
        $customerId = $connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), ['customer_id'])
                ->where('coupon_rule_id = ?', $ruleId)
                ->limit(1)
        );

        return $customerId === false || $customerId === null ? null : (int) $customerId;
    }

    /**
     * Whether any of these requests was quoted with «الشحن مجاني».
     *
     * @param int[] $requestIds
     */
    public function anyFreeShipping(array $requestIds): bool
    {
        if ($requestIds === []) {
            return false;
        }

        $connection = $this->getConnection();

        return (bool) $connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), ['entity_id'])
                ->where('entity_id IN (?)', array_map('intval', $requestIds))
                ->where('free_shipping = 1')
                ->limit(1)
        );
    }

    /**
     * @param int[] $requestIds
     * @return array<int, string> request id => increment id
     */
    public function incrementIds(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        $connection = $this->getConnection();
        $pairs = $connection->fetchPairs(
            $connection->select()
                ->from($this->getMainTable(), ['entity_id', 'increment_id'])
                ->where('entity_id IN (?)', array_map('intval', $requestIds))
                ->order('entity_id ASC')
        );

        $result = [];
        foreach ($pairs as $id => $incrementId) {
            $result[(int) $id] = (string) $incrementId;
        }

        return $result;
    }
}
