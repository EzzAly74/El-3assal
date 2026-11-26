<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Ui\BrandModel;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;

/**
 * Every `model` option, by admin label, for the brand form's searchable
 * multi-select. Labels as labels (see OptionLabels), in the admin's order.
 */
class ModelOptions implements OptionSourceInterface
{
    public function __construct(
        private readonly OptionLabels $optionLabels
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        try {
            $labels = $this->optionLabels->adminLabels(OptionLabels::MODEL);
        } catch (LocalizedException $exception) {
            return [];
        }

        $options = [];

        foreach ($labels as $id => $label) {
            if ($label !== '') {
                $options[] = ['value' => (string) $id, 'label' => $label];
            }
        }

        return $options;
    }
}
