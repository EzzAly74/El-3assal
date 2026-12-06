<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Spartrak\B2b\Model\Form\Requirement as Value;

/**
 * Not asked / optional / required — for the form-field config and the
 * document-type admin form.
 */
class Requirement implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: mixed}>
     */
    public function toOptionArray(): array
    {
        $options = [];

        foreach (Value::all() as $value) {
            $options[] = ['value' => $value, 'label' => Value::label($value)];
        }

        return $options;
    }
}
