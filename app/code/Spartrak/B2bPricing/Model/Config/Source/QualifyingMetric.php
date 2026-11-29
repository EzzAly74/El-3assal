<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Spartrak\B2bPricing\Model\QualifyingMetric as Metric;

class QualifyingMetric implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        $options = [];

        foreach (Metric::all() as $value) {
            $options[] = ['value' => $value, 'label' => Metric::label($value)];
        }

        return $options;
    }
}
