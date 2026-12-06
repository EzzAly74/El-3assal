<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAddress\Model\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * The governorate list as an EAV source model, for an attribute that stores a
 * region id and is edited in the admin as a select.
 *
 * First consumer: Spartrak_B2b's `b2b_governorate` (the "المحافظة" field of the
 * business application). It delegates to GovernorateOptions rather than
 * querying regions itself, so the admin select, the checkout and the account
 * address form cannot disagree about which governorates exist.
 */
class Governorate extends AbstractSource
{
    public function __construct(
        private readonly GovernorateOptions $governorateOptions
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: mixed}>
     */
    public function getAllOptions(): array
    {
        if ($this->_options === null) {
            $this->_options = array_merge(
                [['value' => '', 'label' => __('-- Please Select --')]],
                $this->governorateOptions->toOptionArray()
            );
        }

        return $this->_options;
    }
}
