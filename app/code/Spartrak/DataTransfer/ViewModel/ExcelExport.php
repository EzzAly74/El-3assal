<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\ViewModel;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Store\Model\StoreManagerInterface;

/**
 * System > Data Transfer > Excel Export — what the page may offer.
 *
 * Each section shows only for the role that may use it: the product half
 * needs Spartrak_DataTransfer::product_excel, the order half
 * Spartrak_DataTransfer::order_excel (its controllers enforce the same).
 */
class ExcelExport implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrderConfig $orderConfig
    ) {
    }

    public function canExportProducts(): bool
    {
        return $this->authorization->isAllowed('Spartrak_DataTransfer::product_excel');
    }

    public function canExportOrders(): bool
    {
        return $this->authorization->isAllowed('Spartrak_DataTransfer::order_excel');
    }

    /**
     * Store views, for "the product sheet of this store view" and the order
     * filter.
     *
     * @return array<int, string> store id => "Website / Store / Store view"
     */
    public function getStoreViews(): array
    {
        $views = [];

        foreach ($this->storeManager->getStores() as $store) {
            $views[(int) $store->getId()] = $store->getWebsite()->getName()
                . ' / ' . $store->getGroup()->getName()
                . ' / ' . $store->getName();
        }

        return $views;
    }

    /**
     * @return array<string, string> status code => label
     */
    public function getOrderStatuses(): array
    {
        return array_map('strval', $this->orderConfig->getStatuses());
    }
}
