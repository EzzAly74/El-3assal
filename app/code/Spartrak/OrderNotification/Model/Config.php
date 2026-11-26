<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads Sales Emails > SpareTrak New Order Alert for one store view.
 */
class Config
{
    private const PATH = 'sales_email/spartrak_order_alert/';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH . 'enabled', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getRecipient(int $storeId): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PATH . 'recipient', ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getIdentity(int $storeId): string
    {
        return (string) ($this->scopeConfig->getValue(self::PATH . 'identity', ScopeInterface::SCOPE_STORE, $storeId) ?: 'sales');
    }

    public function getTemplateId(int $storeId): string
    {
        return (string) ($this->scopeConfig->getValue(self::PATH . 'template', ScopeInterface::SCOPE_STORE, $storeId)
            ?: 'sales_email_spartrak_order_alert_template');
    }
}
