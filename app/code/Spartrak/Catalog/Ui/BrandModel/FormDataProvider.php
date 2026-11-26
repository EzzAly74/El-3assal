<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Ui\BrandModel;

use Magento\Eav\Model\ResourceModel\Entity\Attribute\Option\CollectionFactory;
use Magento\Framework\Api\Filter;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;

/**
 * Data for the one-brand form: the brand (read-only) and its linked models.
 *
 * The record is an attribute OPTION, not a row of an entity table, so the
 * collection the parent class insists on is never loaded: getData() answers
 * from the link service for the single brand the form's id filter names.
 */
class FormDataProvider extends AbstractDataProvider
{
    private ?int $brandId = null;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        private readonly BrandModelLinksInterface $links,
        private readonly OptionLabels $optionLabels,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();

        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * The form's id filter names the brand; nothing is filtered in SQL.
     *
     * @inheritDoc
     */
    public function addFilter(Filter $filter)
    {
        if ($filter->getField() === $this->primaryFieldName) {
            $this->brandId = (int) $filter->getValue();
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getData(): array
    {
        $brandId = $this->brandId ?? (int) $this->request->getParam('brand');

        try {
            $labels = $this->optionLabels->adminLabels(OptionLabels::BRAND);
        } catch (LocalizedException $exception) {
            return [];
        }

        if (!isset($labels[$brandId])) {
            return [];
        }

        return [
            $brandId => [
                'brand_option_id' => $brandId,
                'brand_label' => $labels[$brandId],
                'model_option_ids' => array_map('strval', $this->links->getModelIds($brandId)),
            ],
        ];
    }
}
