<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Every Stores > Configuration value this module reads, in one place.
 *
 * A config path spelled out at each call site is the usual way a setting ends
 * up read from two slightly different paths and "not working" on one screen.
 * Nothing outside this class names one.
 */
class Config
{
    private const XML_NOTIFY_ENABLED = 'spartrak_b2b/notifications/enabled';

    private const XML_NOTIFY_IDENTITY = 'spartrak_b2b/notifications/identity';

    private const XML_NOTIFY_APPROVED_TEMPLATE = 'spartrak_b2b/notifications/approved_template';

    private const XML_NOTIFY_REJECTED_TEMPLATE = 'spartrak_b2b/notifications/rejected_template';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isNotificationEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_NOTIFY_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function senderIdentity(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_NOTIFY_IDENTITY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function approvedTemplate(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_NOTIFY_APPROVED_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function rejectedTemplate(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_NOTIFY_REJECTED_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
