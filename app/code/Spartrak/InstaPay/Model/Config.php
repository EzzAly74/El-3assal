<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\InstaPay\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Spartrak\InstaPay\Model\Ui\ConfigProvider;

/**
 * The merchant's InstaPay details, read once and asked for by name.
 *
 * Every consumer - the transfer page, the admin order block, the order comment
 * - would otherwise repeat the same `payment/spartrak_instapay/...` string, and
 * a typo in one of them fails silently as an empty value. Naming the paths once
 * is the whole job.
 */
class Config
{
    private const PATH = 'payment/' . ConfigProvider::CODE . '/';

    /**
     * Where the admin's transfer-steps illustration is uploaded, under
     * pub/media. Must match `upload_dir`/`base_url` in etc/adminhtml/system.xml.
     */
    public const STEPS_IMAGE_DIR = 'spartrak/instapay';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isActive(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH . 'active', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getTitle(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(self::PATH . 'title', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * The number shoppers transfer TO.
     */
    public function getMerchantNumber(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::PATH . 'merchant_number',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * The masked account name InstaPay shows against that number, so a shopper
     * can confirm they are paying the right person before they send anything.
     */
    public function getMerchantName(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::PATH . 'merchant_name',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * The beneficiary bank's name (e.g. بنك مصر), shown beside the account
     * number on the transfer page. Optional: empty hides the row.
     */
    public function getBankName(?int $storeId = null): string
    {
        return $this->value('bank_name', $storeId);
    }

    /**
     * The beneficiary account number the transfer is credited to.
     * Optional: empty hides the row.
     */
    public function getBankAccountNumber(?int $storeId = null): string
    {
        return $this->value('bank_account_number', $storeId);
    }

    /**
     * The transfer-steps illustration, as stored by the admin's image upload:
     * a path relative to self::STEPS_IMAGE_DIR under pub/media, or ''.
     */
    public function getStepsImage(?int $storeId = null): string
    {
        return $this->value('steps_image', $storeId);
    }

    /**
     * The illustration's text alternative (CLAUDE.md section 15 — an
     * instructional image is content, not decoration).
     */
    public function getStepsImageAlt(?int $storeId = null): string
    {
        return $this->value('steps_image_alt', $storeId);
    }

    private function value(string $field, ?int $storeId): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PATH . $field, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * Whether the method is usable at all.
     *
     * Active is not enough: without a transfer number there is nowhere for the
     * money to go, and showing the method anyway would collect receipts for
     * transfers nobody received. The checkout and the transfer page both ask
     * this rather than `isActive()` alone.
     */
    public function isUsable(?int $storeId = null): bool
    {
        return $this->isActive($storeId) && $this->getMerchantNumber($storeId) !== '';
    }
}
