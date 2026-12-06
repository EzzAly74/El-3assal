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

    /** The final refusal ("Reject"), with the admin's reason. */
    private const XML_NOTIFY_REJECTED_TEMPLATE = 'spartrak_b2b/notifications/rejected_template';

    /** "Request changes": the application is back with the applicant. */
    private const XML_NOTIFY_CHANGES_TEMPLATE = 'spartrak_b2b/notifications/changes_template';

    private const XML_DOCUMENT_MAX_SIZE_MB = 'spartrak_b2b/documents/max_size_mb';

    /** Mirrors the digits-range validation in system.xml. */
    private const MAX_SIZE_MB_CEILING = 20;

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

    public function changesTemplate(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_NOTIFY_CHANGES_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Upload ceiling per document, in bytes.
     *
     * Clamped to 1..20 MB whatever is stored: the admin field validates the
     * range, but a value written straight to core_config_data must not be
     * able to turn the upload endpoint into a disk-filling one.
     */
    public function documentMaxBytes(?int $websiteId = null): int
    {
        $megabytes = (int) $this->scopeConfig->getValue(
            self::XML_DOCUMENT_MAX_SIZE_MB,
            ScopeInterface::SCOPE_WEBSITE,
            $websiteId
        );

        return max(1, min(self::MAX_SIZE_MB_CEILING, $megabytes)) * 1024 * 1024;
    }
}
