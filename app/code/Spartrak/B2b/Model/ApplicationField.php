<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\Model\AbstractModel;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;

/**
 * One registration number of Step 3 as the admin configured it in
 * B2B › Application Fields: its labels and placeholders in both languages
 * and, per account type, whether it is asked and required. The code is one
 * of Form\RegistrationField::all(); the rows are seeded, never added.
 *
 * @method string getCode()
 */
class ApplicationField extends AbstractModel
{
    /** @var string */
    protected $_eventPrefix = 'spartrak_b2b_application_field';

    protected function _construct(): void
    {
        $this->_init(ApplicationFieldResource::class);
    }
}
