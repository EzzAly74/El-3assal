<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\B2bPricing\Model\Config;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;

/**
 * The product page's quantity control for an approved business account.
 *
 * Figma (desktop 1605:115537 / 1606:124871, mobile 1615:138542): every
 * approved B2B state draws a +/− stepper starting at 25, where a retail
 * shopper gets the "1" dropdown. The number is admin config
 * (Config::businessDefaultQty()); the stock rules — minimum, increments,
 * maximum — still come from Magento and still win.
 *
 * Cache-safe: the product page varies by customer group (core's HTTP
 * context), and "is this a business group" is a function of the group.
 */
class BusinessQuantity implements ArgumentInterface
{
    private ?bool $isBusiness = null;

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly AudienceGroups $audienceGroups,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function isBusiness(): bool
    {
        return $this->isBusiness ??= $this->audienceGroups->forGroup(
            (int) $this->customerSession->getCustomerGroupId()
        ) !== null;
    }

    /**
     * The quantity to start at.
     *
     * @param int $current    what the page would start at anyway: min_sale_qty,
     *                        or the line's quantity when editing a cart item
     * @param int $first      the first quantity the stock rules accept
     * @param int $step       qty increments (1 when none)
     * @param int $maxAllowed max_sale_qty, 0 when unlimited
     */
    public function startingQty(Product $product, int $current, int $first, int $step, int $maxAllowed): int
    {
        if (!$this->isBusiness() || $this->isCartEdit($product)) {
            return $current;
        }

        $step = max(1, $step);
        $qty = max($current, $first, $this->config->businessDefaultQty($this->websiteId()));

        // On the increments grid, as every submitted quantity must be.
        $qty = (int) (ceil($qty / $step) * $step);

        if ($maxAllowed > 0 && $qty > $maxAllowed) {
            $qty = (int) (floor($maxAllowed / $step) * $step);
        }

        return max($first, $qty);
    }

    /**
     * Editing a cart line: the quantity it already holds is the shopper's
     * own choice and is never replaced.
     */
    private function isCartEdit(Product $product): bool
    {
        $preconfigured = $product->getPreconfiguredValues();

        return $preconfigured !== null && (float) $preconfigured->getData('qty') > 0;
    }

    private function websiteId(): ?int
    {
        return (int) $this->storeManager->getStore()->getWebsiteId() ?: null;
    }
}
