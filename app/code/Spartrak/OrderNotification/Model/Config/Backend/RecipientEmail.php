<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Spartrak\OrderNotification\Model\RecipientAddress;

/**
 * Server-side validation of "Send Alerts To". The field's `validate-email`
 * class is a convenience for the admin; this is the control (CLAUDE.md
 * section 17), and it refuses the save with the reason shown on the page.
 *
 * Empty is allowed only while the alert is switched off — an enabled alert
 * with nowhere to go is a silent failure waiting to happen.
 */
class RecipientEmail extends Value
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly RecipientAddress $recipientAddress,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = trim((string) $this->getValue());
        $enabled = (string) $this->getFieldsetDataValue('enabled');

        if ($value === '' && $enabled !== '1') {
            $this->setValue('');

            return parent::beforeSave();
        }

        $this->setValue($this->recipientAddress->normalise($value));

        return parent::beforeSave();
    }
}
