<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Every option of one attribute with every label it has, in ONE query.
 *
 * Used where option LABELS have to be turned into ids in bulk — the brand/model
 * Excel sheet, the product-sheet pair check — and where the attribute's own
 * source model is the wrong tool: Table::getOptionId() matches a label against
 * the option ID as well as the label text, so the model "80" would resolve to
 * whatever option happens to have option_id 80. This reads labels as labels.
 */
class AttributeOptionLabels
{
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @return array<int, array{id: int, admin: string, labels: string[]}>
     *         in the admin's option order; `labels` holds the store-view labels
     */
    public function load(int $attributeId): array
    {
        if ($attributeId <= 0) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from(['option' => $this->resource->getTableName('eav_attribute_option')], ['option_id'])
                ->join(
                    ['value' => $this->resource->getTableName('eav_attribute_option_value')],
                    'value.option_id = option.option_id',
                    ['store_id', 'value']
                )
                ->where('option.attribute_id = ?', $attributeId)
                ->order(['option.sort_order ASC', 'option.option_id ASC', 'value.store_id ASC'])
        );

        $options = [];

        foreach ($rows as $row) {
            $id = (int) $row['option_id'];
            $label = trim((string) $row['value']);
            $options[$id] ??= ['id' => $id, 'admin' => '', 'labels' => []];

            if ((int) $row['store_id'] === 0) {
                $options[$id]['admin'] = $label;
            } elseif ($label !== '') {
                $options[$id]['labels'][] = $label;
            }
        }

        return array_values($options);
    }
}
