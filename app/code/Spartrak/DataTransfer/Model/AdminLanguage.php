<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Which language the sheets speak: the signed-in admin's own interface
 * locale (Account Setting > Interface Locale), not the store's. In the
 * adminhtml area ResolverInterface IS the backend resolver, which applies the
 * user's interface locale.
 *
 * An admin working in Arabic gets right-to-left sheets and Arabic column
 * headers — attribute headers in the ARABIC STORE VIEW's own attribute
 * labels, the ones shoppers see. Everyone else gets left-to-right sheets and
 * the attributes' default labels.
 */
class AdminLanguage
{
    private ?int $arabicStoreId = null;
    private bool $arabicStoreResolved = false;

    public function __construct(
        private readonly ResolverInterface $localeResolver,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isArabic(): bool
    {
        return str_starts_with(strtolower((string) $this->localeResolver->getLocale()), 'ar');
    }

    /**
     * The first store view whose locale is Arabic, or null — where Arabic
     * attribute labels are read from.
     */
    public function arabicStoreId(): ?int
    {
        if ($this->arabicStoreResolved) {
            return $this->arabicStoreId;
        }

        $this->arabicStoreResolved = true;

        foreach ($this->storeManager->getStores() as $store) {
            $locale = (string) $this->scopeConfig->getValue(
                DirectoryHelper::XML_PATH_DEFAULT_LOCALE,
                ScopeInterface::SCOPE_STORE,
                (int) $store->getId()
            );

            if (str_starts_with(strtolower($locale), 'ar')) {
                return $this->arabicStoreId = (int) $store->getId();
            }
        }

        return null;
    }
}
