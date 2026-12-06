<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Stores › Configuration › Customers › B2B Accounts › Requests for Quotation.
 * The numbers Figma prints in captions (5 MB, 4 quotes and 6 lines a page)
 * are the defaults in etc/config.xml, not constants.
 */
class Config
{
    private const PREFIX = 'spartrak_b2b/rfq/';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'enabled', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function maxFileBytes(?int $storeId = null): int
    {
        return max(1, $this->int('max_file_mb', $storeId)) * 1048576;
    }

    public function maxFileMb(?int $storeId = null): int
    {
        return max(1, $this->int('max_file_mb', $storeId));
    }

    public function quotesPerPage(?int $storeId = null): int
    {
        return max(1, $this->int('quotes_per_page', $storeId));
    }

    public function linesPerPage(?int $storeId = null): int
    {
        return max(1, $this->int('lines_per_page', $storeId));
    }

    public function couponValidityDays(?int $storeId = null): int
    {
        return max(1, $this->int('coupon_validity_days', $storeId));
    }

    public function senderIdentity(?int $storeId = null): string
    {
        return $this->string('sender_identity', $storeId);
    }

    public function salesEmail(?int $storeId = null): string
    {
        return $this->string('sales_email', $storeId);
    }

    public function template(string $name, ?int $storeId = null): string
    {
        return $this->string($name . '_template', $storeId);
    }

    private function int(string $field, ?int $storeId): int
    {
        return (int) $this->scopeConfig->getValue(self::PREFIX . $field, ScopeInterface::SCOPE_STORE, $storeId);
    }

    private function string(string $field, ?int $storeId): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PREFIX . $field, ScopeInterface::SCOPE_STORE, $storeId));
    }
}
