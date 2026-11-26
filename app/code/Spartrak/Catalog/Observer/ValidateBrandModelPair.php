<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Observer;

use Magento\Catalog\Model\Product;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;

/**
 * The admin product form's brand/model check — the same rule the Excel sheet
 * applies (Model\BrandModel\ProductRowValidator): a linked model may only be
 * saved together with a brand it is linked to.
 *
 * Registered for the adminhtml area only (etc/adminhtml/events.xml), and it
 * only looks at a product whose brand or model is being set or changed, so
 * editing anything else on a product whose stored pair predates the links is
 * never blocked. Cost when it does run: one indexed query.
 */
class ValidateBrandModelPair implements ObserverInterface
{
    public function __construct(
        private readonly BrandModelLinksInterface $links,
        private readonly OptionLabels $optionLabels
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function execute(Observer $observer): void
    {
        $product = $observer->getEvent()->getData('product');

        if (!$product instanceof Product) {
            return;
        }

        $isNew = !$product->getId();

        if (!$isNew
            && !$product->dataHasChangedFor(OptionLabels::BRAND)
            && !$product->dataHasChangedFor(OptionLabels::MODEL)
        ) {
            return;
        }

        $brandId = (int) $product->getData(OptionLabels::BRAND);
        $modelId = (int) $product->getData(OptionLabels::MODEL);

        if ($this->links->isAllowed($brandId, $modelId)) {
            return;
        }

        $brands = $this->optionLabels->adminLabels(OptionLabels::BRAND);
        $models = $this->optionLabels->adminLabels(OptionLabels::MODEL);
        $allowed = array_map(
            static fn (int $id): string => $brands[$id] ?? (string) $id,
            $this->links->getBrandIds($modelId)
        );

        throw new LocalizedException(__(
            'The model "%1" belongs to %2, not to the brand "%3". Choose a matching brand or model, or link them in Catalog > Inventory > Brands & Models.',
            $models[$modelId] ?? (string) $modelId,
            implode(', ', $allowed),
            $brands[$brandId] ?? (string) $brandId
        ));
    }
}
