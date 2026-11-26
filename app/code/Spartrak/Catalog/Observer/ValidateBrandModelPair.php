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
use Spartrak\Catalog\Model\BrandModel\ModelValues;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;

/**
 * The admin product form's brand/model check — the same rule the Excel sheet
 * applies (Model\BrandModel\ProductRowValidator): a product's models must all
 * belong to its brand.
 *
 * ===========================================================================
 * MANY MODELS, ONE BRAND, ONE RULE PER MODEL
 * ===========================================================================
 * `model` is a multiselect (Setup\Patch\Data\AllowManyModelsPerProduct)
 * because one part fits several machines. The relation is unchanged by that:
 * each chosen model must be linked to the chosen brand, or be linked to no
 * brand at all. A product is legal when every one of its models is — so the
 * refusal NAMES the ones that are not, and says which brands each belongs to.
 *
 * Registered for the adminhtml area only (etc/adminhtml/events.xml), and it
 * only looks at a product whose brand or model list is being set or changed,
 * so editing anything else on a product whose stored pair predates the links
 * is never blocked. Cost when it does run: one indexed query for the whole
 * list, however many models it holds.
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

        if (!$this->isPairBeingSet($product)) {
            return;
        }

        $brandId = (int) $product->getData(OptionLabels::BRAND);
        $modelIds = ModelValues::toIds($product->getData(OptionLabels::MODEL));
        $rejected = $this->links->rejectedModels($brandId, $modelIds);

        if ($rejected === []) {
            return;
        }

        $brands = $this->optionLabels->adminLabels(OptionLabels::BRAND);
        $models = $this->optionLabels->adminLabels(OptionLabels::MODEL);

        /*
         * ONE MESSAGE, EVERY OFFENDING MODEL, each with the brands it does
         * belong to. Saving a product with three wrong models and being told
         * about one of them is three round trips through a form that has
         * already lost the rest of the edit.
         */
        $details = array_map(
            function (int $modelId) use ($brands, $models): string {
                $allowed = array_map(
                    static fn (int $id): string => $brands[$id] ?? (string) $id,
                    $this->links->getBrandIds($modelId)
                );

                return (string) __(
                    '"%1" belongs to %2',
                    $models[$modelId] ?? (string) $modelId,
                    implode(', ', $allowed)
                );
            },
            $rejected
        );

        throw new LocalizedException(__(
            'These models do not belong to the brand "%1": %2. Choose a different brand or remove them, '
            . 'or link them in Catalog > Inventory > Brands & Models.',
            $brands[$brandId] ?? (string) $brandId,
            implode((string) __('; '), $details)
        ));
    }

    /**
     * Is this save touching the pair at all?
     *
     * A new product always is — it has no stored pair to leave alone. An
     * existing one is checked only when the brand or the MODEL SET changes.
     *
     * The model half cannot use `dataHasChangedFor()`: that compares the
     * stored string "12,13" with the form's posted array ['12','13'] and
     * answers "changed" every time, which would apply the rule to every
     * product update and report an old mismatch on a row nobody touched. See
     * Model\BrandModel\ModelValues::hasChanged().
     */
    private function isPairBeingSet(Product $product): bool
    {
        if (!$product->getId()) {
            return true;
        }

        return $product->dataHasChangedFor(OptionLabels::BRAND)
            || ModelValues::hasChanged(
                $product->getOrigData(OptionLabels::MODEL),
                $product->getData(OptionLabels::MODEL)
            );
    }
}
