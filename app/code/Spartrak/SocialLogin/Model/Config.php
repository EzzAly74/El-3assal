<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Stores > Configuration > Customers > Social Sign-in > Google.
 *
 * THE SECRET ARRIVES ALREADY DECRYPTED. etc/config.xml declares
 * `client_secret` with backend_model Encrypted, and Magento's
 * MetadataConfigTypeProcessor runs that model's processValue() — a decrypt —
 * whenever the value is read through ScopeConfig. Decrypting it again here
 * turned the real secret into garbage, which Google answered with "The
 * provided client secret is invalid".
 */
class Config
{
    private const XML_ENABLED = 'spartrak_social/google/enabled';
    private const XML_CLIENT_ID = 'spartrak_social/google/client_id';
    private const XML_CLIENT_SECRET = 'spartrak_social/google/client_secret';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * On only when switched on AND both credentials are present, so a half-
     * configured store never shows a button that can only fail.
     */
    public function isGoogleEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE, $storeId)
            && $this->getGoogleClientId($storeId) !== ''
            && $this->getGoogleClientSecret($storeId) !== '';
    }

    public function getGoogleClientId(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_CLIENT_ID, ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getGoogleClientSecret(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_CLIENT_SECRET, ScopeInterface::SCOPE_STORE, $storeId));
    }
}
