<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ApplicationField;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Spartrak\B2b\Model\ResourceModel\ApplicationField\CollectionFactory;

/**
 * Feeds the application-field edit form. A rejected save is restored from
 * the data persistor, so the admin sees what they typed next to the error.
 */
class DataProvider extends AbstractDataProvider
{
    public const PERSIST_KEY = 'spartrak_b2b_application_field';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $loadedData = null;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param DataPersistorInterface $dataPersistor
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly DataPersistorInterface $dataPersistor,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();

        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * @inheritDoc
     *
     * @return array<string, array<string, mixed>>
     */
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $this->loadedData = [];

        foreach ($this->collection->getItems() as $field) {
            $this->loadedData[(string) $field->getId()] = $field->getData();
        }

        $persisted = $this->dataPersistor->get(self::PERSIST_KEY);

        if (is_array($persisted) && isset($persisted['code'])) {
            $this->loadedData[(string) $persisted['code']] = $persisted;
            $this->dataPersistor->clear(self::PERSIST_KEY);
        }

        return $this->loadedData;
    }
}
