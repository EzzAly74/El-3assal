<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Spartrak\B2bPricing\Model\AssignmentMode as Mode;

/**
 * The assignment-mode options, for the tier form's select and the grid
 * column's label lookup.
 */
class AssignmentMode implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        $options = [];

        foreach (Mode::all() as $value) {
            $options[] = ['value' => $value, 'label' => Mode::label($value)];
        }

        return $options;
    }
}
