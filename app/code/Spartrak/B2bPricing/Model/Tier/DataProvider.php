<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\Collection;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\Tier;

/**
 * Feeds the tier edit form.
 *
 * The exclusions are not columns on the tier row — they are two link tables
 * — so they are fetched here and flattened into the shape the two form
 * fields expect. Controller\Adminhtml\Tier\Save does the reverse.
 */
class DataProvider extends AbstractDataProvider
{
    public const PERSIST_KEY = 'spartrak_b2bpricing_tier';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $loadedData = null;

    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly Exclusions $exclusions,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();

        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $this->loadedData = [];

        /** @var Collection $collection */
        $collection = $this->collection;

        /** @var Tier $tier */
        foreach ($collection->getItems() as $tier) {
            $tierId = (int) $tier->getId();

            $data = $tier->getData();
            $data['excluded_category_ids'] = $this->exclusions->categoryIdsFor($tierId);
            // One per line is what an admin pasting from a spreadsheet
            // column ends up with, and what the field's notice promises.
            $data['excluded_skus'] = implode("\n", $this->exclusions->skusFor($tierId));

            $this->loadedData[$tierId] = $data;
        }

        $persisted = $this->dataPersistor->get(self::PERSIST_KEY);

        if ($persisted) {
            $tierId = (int) ($persisted['tier_id'] ?? 0);
            $this->loadedData[$tierId] = $persisted;
            $this->dataPersistor->clear(self::PERSIST_KEY);
        }

        return $this->loadedData;
    }
}
