<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Config\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Spartrak\B2b\Model\AccountType as Type;

/**
 * The option list behind the b2b_account_type customer attribute.
 *
 * An EAV source model rather than eav_attribute_option rows, so the stored
 * value stays the literal 'company' / 'distributor'. Model\AccountType's
 * docblock explains why that matters for the price index.
 */
class AccountType extends AbstractSource
{
    /**
     * @inheritDoc
     */
    public function getAllOptions(): array
    {
        $options = [['value' => '', 'label' => __('Retail (not a business account)')]];

        foreach (Type::all() as $value) {
            $options[] = ['value' => $value, 'label' => Type::label($value)];
        }

        return $options;
    }
}
