<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Spartrak\Catalog\ViewModel\BrandNavigation;
use Spartrak\Homepage\Model\Cascade\ModelOptions;
use Spartrak\Homepage\Model\ResourceModel\CascadeCategoryIndex;

/**
 * Options for the "بتدور علي ايه؟" cascading finder (Figma 595:15843) and the
 * category page's quick-search dialog, which is the same finder.
 *
 * ===========================================================================
 * THE FIVE FIELDS, IN ORDER, AND WHAT EACH IS BUILT ON (2026-11-24)
 * ===========================================================================
 *   1. الماركة      Brand             the `brand` attribute's options
 *   2. الموديل      Model             the brand's linked models that have
 *                                     products (Model\Cascade\ModelOptions)
 *   3. نوع القطعة   Part Type         top-level categories       <- narrowed
 *   4. مجموعة القطع  Part Subassembly  children of the Part Type  <- cascades
 *   5. اسم القطعة   Part Name         children of the Subassembly <- cascades
 *
 * The business moved Brand and Model to the front. Figma 595:15843 draws the
 * same five slots in the same grid, so only the order changed.
 *
 * Brand is always open; Model opens once Brand is chosen; Part Type is always
 * open; Subassembly and Part Name open as a chain. No field is required: the
 * search runs on whatever has been chosen.
 *
 * NO DEAD ENDS. Once Brand (and Model) are chosen, every category level lists
 * only categories that hold a product with that brand (and model) —
 * ResourceModel\CascadeCategoryIndex, one query per level. Part Type ships in
 * the page for the no-brand case and is re-fetched by Controller\Ajax\
 * CascadeOptions once Brand or Model changes; levels 4 and 5 are always
 * fetched on demand, so a page never serialises the whole tree.
 *
 * ===========================================================================
 * WHERE "SHOW RESULTS" GOES
 * ===========================================================================
 * The deepest selected category's own URL, with `?brand=<optionId>` and
 * `?model=<optionId>` appended for whichever are chosen — both are real
 * filterable attributes, so the category page's own layered navigation
 * applies them. With no category, it falls back to the SAME url the header's
 * brand tiles use (or the model's equivalent, built by the same rule in
 * Spartrak\Catalog\Model\AttributeFilterUrl). No new search route is invented
 * for the submit.
 */
class CascadeOptions implements ArgumentInterface
{
    /** @var array<string, array<int, array{value: int, label: string, url: string}>> */
    private array $childCache = [];

    public function __construct(
        private readonly BrandNavigation $brandNavigation,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly ModelOptions $modelOptions,
        private readonly LoggerInterface $logger,
        private readonly CascadeCategoryIndex $categoryIndex
    ) {
    }

    /**
     * Whether to render the Model field. Its options arrive over AJAX.
     */
    public function hasModelField(): bool
    {
        return $this->modelOptions->isAvailable();
    }

    /**
     * Brand options — the same list, order and URLs the header uses.
     *
     * @return array<int, array{label: string, value: string, url: string}>
     */
    public function getBrands(): array
    {
        $brands = [];

        foreach ($this->brandNavigation->getBrands() as $brand) {
            $brands[] = [
                'label' => $brand['label'],
                'value' => $brand['value'],
                'url' => $brand['url'],
            ];
        }

        return $brands;
    }

    /**
     * Part Type: the store's own root children, narrowed to the chosen brand /
     * model when there is one.
     *
     * @return array<int, array{value: int, label: string, url: string}>
     */
    public function getTopCategories(int $brandOptionId = 0, int $modelOptionId = 0): array
    {
        try {
            $rootId = (int) $this->storeManager->getStore()->getRootCategoryId();
        } catch (\Exception $exception) {
            $this->logger->warning(
                'Spartrak_Homepage: cascade finder could not resolve the store root: '
                . $exception->getMessage()
            );

            return [];
        }

        return $this->getChildren($rootId, $brandOptionId, $modelOptionId);
    }

    /**
     * Children of one category — the query behind every cascade step.
     *
     * ONE flat query per level, selecting only what a dropdown row needs,
     * filtered to active + in-menu categories so the finder can never offer a
     * dead end a shopper cannot reach any other way. With a brand and/or model
     * chosen, a second indexed query keeps only the children holding such a
     * product (ResourceModel\CascadeCategoryIndex).
     *
     * Each option carries its own storefront URL: that is what the submit
     * navigates to, so the button leads to a real category page instead of a
     * synthesised search query. Resolving it here — where the category is
     * already loaded — costs nothing extra.
     *
     * @return array<int, array{value: int, label: string, url: string}>
     */
    public function getChildren(int $parentId, int $brandOptionId = 0, int $modelOptionId = 0): array
    {
        if ($parentId <= 0) {
            return [];
        }

        $key = $parentId . '|' . max(0, $brandOptionId) . '|' . max(0, $modelOptionId);

        if (isset($this->childCache[$key])) {
            return $this->childCache[$key];
        }

        try {
            $collection = $this->categoryCollectionFactory->create();
            // url_path as well as url_key: getUrl() needs it to build the
            // full path for a nested category without a per-row lookup.
            $collection->addAttributeToSelect(['name', 'url_key', 'url_path']);
            $collection->addFieldToFilter('parent_id', $parentId);
            $collection->addAttributeToFilter('is_active', 1);
            $collection->addAttributeToFilter('include_in_menu', 1);
            $collection->addAttributeToSort('position', 'ASC');

            $options = [];
            /** @var Category $category */
            foreach ($collection as $category) {
                $options[] = [
                    'value' => (int) $category->getId(),
                    'label' => (string) $category->getName(),
                    'url' => (string) $category->getUrl(),
                ];
            }

            return $this->childCache[$key] = $this->narrow($options, $brandOptionId, $modelOptionId);
        } catch (\Exception $exception) {
            $this->logger->error(
                'Spartrak_Homepage: cascade finder failed loading children of ' . $parentId
                . ': ' . $exception->getMessage(),
                ['exception' => $exception]
            );

            return $this->childCache[$key] = [];
        }
    }

    /**
     * Keeps the categories holding a product with the chosen brand / model.
     *
     * @param array<int, array{value: int, label: string, url: string}> $options
     * @return array<int, array{value: int, label: string, url: string}>
     */
    private function narrow(array $options, int $brandOptionId, int $modelOptionId): array
    {
        if ($options === [] || ($brandOptionId <= 0 && $modelOptionId <= 0)) {
            return $options;
        }

        $attributeIds = $this->modelOptions->getFilterAttributeIds();
        $filters = [];

        if ($brandOptionId > 0 && $attributeIds['brand'] > 0) {
            $filters[$attributeIds['brand']] = $brandOptionId;
        }

        if ($modelOptionId > 0 && $attributeIds['model'] > 0) {
            $filters[$attributeIds['model']] = $modelOptionId;
        }

        if ($filters === []) {
            return $options;
        }

        $keep = array_flip($this->categoryIndex->filterCategoryIds(
            (int) $this->storeManager->getStore()->getId(),
            array_column($options, 'value'),
            $filters
        ));

        return array_values(array_filter(
            $options,
            static fn (array $option): bool => isset($keep[$option['value']])
        ));
    }

    /**
     * True when there is enough real data for the finder to be usable at all.
     *
     * A finder with no brands, no categories AND no model attribute is a form
     * that cannot produce a result, so the section renders nothing rather than
     * a dead card.
     */
    public function hasOptions(): bool
    {
        return $this->getBrands() !== [] || $this->getTopCategories() !== [] || $this->hasModelField();
    }
}
