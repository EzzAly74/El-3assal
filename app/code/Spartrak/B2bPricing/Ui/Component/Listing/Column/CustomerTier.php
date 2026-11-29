<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory as TierCollectionFactory;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;
use Spartrak\B2bPricing\Model\Tier;
use Spartrak\B2bPricing\Model\Tier\TierLabel;

/**
 * Which tier each customer on this page of the grid is in.
 *
 * WHY THIS IS NOT A COLUMN ON customer_grid_flat
 * ==============================================
 * Putting it there would mean a customer attribute for the tier, kept in
 * step with spartrak_b2b_tier_customer by something, and reindexed before it
 * could be read. Two sources of the same fact, one of them stale between
 * reindexes — on a screen whose whole job is to show the current state.
 *
 * TWO QUERIES PER PAGE, NOT TWO PER ROW
 * =====================================
 * prepareDataSource() is handed the whole page at once, so the memberships
 * for its twenty rows come back in ONE query and the tiers in another. A
 * naive implementation that asked per row would be the classic grid N+1.
 */
class CustomerTier extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly TierAssignment $assignments,
        private readonly TierCollectionFactory $tierCollectionFactory,
        private readonly TierLabel $tierLabel,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritDoc
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (empty($dataSource['data']['items'])) {
            return $dataSource;
        }

        $fieldName = $this->getData('name');

        $customerIds = array_values(array_filter(array_map(
            static fn (array $item): int => (int) ($item['entity_id'] ?? 0),
            $dataSource['data']['items']
        )));

        $tierIdByCustomer = $this->assignments->tierIdsFor($customerIds);
        $labels = $this->tierLabels(array_values(array_unique($tierIdByCustomer)));

        foreach ($dataSource['data']['items'] as &$item) {
            $customerId = (int) ($item['entity_id'] ?? 0);
            $tierId = $tierIdByCustomer[$customerId] ?? null;

            $item[$fieldName] = $tierId === null
                ? ''
                : ($labels[$tierId] ?? (string) $tierId);
        }

        return $dataSource;
    }

    /**
     * @param int[] $tierIds
     * @return array<int, string>
     */
    private function tierLabels(array $tierIds): array
    {
        if ($tierIds === []) {
            return [];
        }

        $collection = $this->tierCollectionFactory->create();
        $collection->addFieldToFilter('tier_id', ['in' => $tierIds]);

        $labels = [];

        /** @var Tier $tier */
        foreach ($collection as $tier) {
            $labels[(int) $tier->getId()] = $this->tierLabel->for($tier);
        }

        return $labels;
    }
}
