<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Config\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Spartrak\B2b\Model\ApplicationStatus as Status;

/**
 * The option list behind the b2b_status customer attribute.
 */
class ApplicationStatus extends AbstractSource
{
    /**
     * @inheritDoc
     */
    public function getAllOptions(): array
    {
        $options = [['value' => '', 'label' => __('Not applicable')]];

        foreach (Status::all() as $value) {
            $options[] = ['value' => $value, 'label' => Status::label($value)];
        }

        return $options;
    }
}
