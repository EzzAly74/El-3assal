<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Block\Product;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Block\Html\Breadcrumbs as BreadcrumbsBlock;

/**
 * PDP — fills the storefront breadcrumb with the product's category path,
 * SERVER-SIDE, the same way the category page fills it.
 *
 * ===========================================================================
 * WHAT WAS THERE BEFORE, AND WHY IT SHOWED NO CATEGORIES AT ALL
 * ===========================================================================
 * Magento_Catalog's own catalog_product_view.xml re-points the shared
 * `breadcrumbs` block at Magento_Catalog::product/breadcrumbs.phtml, which
 * emits an EMPTY <div data-mage-init='{"breadcrumbs":{...}}'> and hands the
 * job to JavaScript. That widget
 * (Magento_Catalog/view/frontend/web/js/product/breadcrumbs.js) does not read
 * the product's categories from the database — it reads them out of the TOP
 * MENU'S DOM:
 *
 *     categoryItemSelector: '.category-item',
 *     menuContainer:        '[data-action="navigation"] > ul'
 *
 * It matches `.category-item > a[href="<category url>"]`, then climbs to each
 * parent crumb through Magento's `nav-1-2-3` class naming.
 *
 * This theme replaced the top menu outright: Magento_Theme/templates/html/
 * topmenu.phtml renders <nav class="spartrak-mega-nav">, which carries no
 * `data-action="navigation"`, no `.category-item` and no `nav-N-N` classes —
 * by design, because those are core Luma markup and Figma's mega-nav is not
 * Luma's menu. So `_resolveCategoryMenuItem()` matched nothing on every PDP
 * and the crumb rendered as "الرئيسية ‹ اسم المنتج", with the whole category
 * path missing. Nothing was broken in the menu; the breadcrumb was simply
 * reading its data from the wrong place.
 *
 * ===========================================================================
 * WHY THE FIX IS SERVER-SIDE AND NOT "PUT THE CLASSES BACK IN THE MENU"
 * ===========================================================================
 * Feeding the JS the class names it wants would mean shaping the header's
 * markup around a breadcrumb parser, and would keep every cost the JS route
 * carries (CLAUDE.md sections 4, 12 and 13):
 *
 *   * the widget, mage/template, text!...breadcrumbs.html, jquery-ui-modules/
 *     widget and two RequireJS mixins all load on the PDP purely to draw one
 *     row of text;
 *   * the row is absent at first paint and injected afterwards, so it shifts
 *     everything below it — CLS on an above-the-fold element;
 *   * it cannot resolve a category the menu does not contain (anything with
 *     "Include in Menu" off, or below the menu's depth), which silently
 *     truncates the trail;
 *   * and it is invisible to any crawler that does not execute the module's
 *     JS, so the page ships no breadcrumb trail to search engines.
 *
 * Rendering the crumbs in PHP removes all four at once, and the data is
 * already in `catalog_category_product`.
 *
 * ===========================================================================
 * WHY THE CATEGORY IS NOT TAKEN FROM THE REGISTRY (THE FPC TRAP)
 * ===========================================================================
 * The obvious shortcut is what the category page does — read
 * `current_category` out of the registry and hand it to
 * Magento\Catalog\Helper\Data::getBreadcrumbPath(). On the PDP that is
 * actively wrong, and the bug it creates is a cache-poisoning one rather than
 * a cosmetic one.
 *
 * Magento\Catalog\Helper\Product::initProduct() (2.4.8, lines 441-461) fills
 * that registry key like this:
 *
 *     $categoryId = $params->getCategoryId();
 *     if (!$categoryId && $categoryId !== false) {
 *         $lastId = $this->_catalogSession->getLastVisitedCategoryId();
 *         if ($product->canBeShowInCategory($lastId)) {
 *             $categoryId = $lastId;
 *         }
 *     }
 *
 * — when the URL says nothing, the category comes from THE VISITOR'S SESSION.
 * `full_page` cache is enabled on this install (app/etc/env.php) and a PDP is
 * a cacheable page, so the first visitor's session would be baked into the
 * cached HTML and then served to everybody else. That is precisely why core
 * went to JavaScript for this in the first place, and it is the one thing
 * this class must not reproduce.
 *
 * So the trail is derived only from inputs that are identical for every
 * visitor of a given URL:
 *
 *   1. the `category` REQUEST PARAM, when the URL carries one. That covers
 *      "Use Categories Path for Product URLs" (the rewrite resolves to
 *      catalog/product/view/id/X/category/Y) and any explicit ?category=
 *      link. It varies per URL and the FPC keys on the URL, so honouring it
 *      is safe AND makes the crumb match the path the shopper clicked;
 *   2. otherwise the DEEPEST category the product is assigned to inside this
 *      store's root, ties broken by the lowest id. Deepest = most specific,
 *      which is the trail a shopper expects; the tie-break exists only so the
 *      answer is stable — an unstable pick would give two visitors different
 *      crumbs for the same URL and make the cached copy a coin flip.
 *
 * ===========================================================================
 * COST
 * ===========================================================================
 * Two indexed collection loads per uncached PDP render, both behind the FPC:
 * one over the product's assigned category ids (entity table only — id, path
 * and level are columns; the single EAV join is the is_active filter), and one
 * over the two to four ids in the chosen category's path, which fetches the
 * names and JOINS url_rewrite so `getUrl()` costs nothing per crumb instead
 * of one url-rewrite lookup each.
 *
 * ===========================================================================
 * WHY A BLOCK THAT RENDERS NOTHING
 * ===========================================================================
 * This is core's own pattern for breadcrumbs, not an invention:
 * Magento\Catalog\Block\Breadcrumbs (the category page) and
 * Magento\CatalogSearch\Block\Result (the search page) both fill the shared
 * block imperatively from `_prepareLayout()`, because Magento\Theme\Block\
 * Html\Breadcrumbs takes its crumbs through `addCrumb()` and layout XML has
 * no way to call it.
 *
 * Extending AbstractBlock rather than Template is what makes it silent —
 * AbstractBlock::_toHtml() returns '' — and the layout mounts it as a CHILD
 * of `breadcrumbs`, which buys two guarantees for free: the parent block is
 * always generated before this one, whatever container the theme moves the
 * crumb into, and html/breadcrumbs.phtml never calls getChildHtml(), so there
 * is no second way for this block to reach the page.
 *
 * Crumbs go in through the same public addCrumb() the rest of the storefront
 * uses, so Spartrak\Search\Plugin\Block\Html\RemoveSearchCrumb and anything
 * else plugged into that seam keeps working here.
 */
class Breadcrumbs extends AbstractBlock
{
    /**
     * The shared storefront breadcrumb block, declared once in Magento_Theme's
     * default.xml and moved into `columns.top` by this theme's
     * Magento_Theme/layout/default.xml.
     */
    private const BREADCRUMBS_BLOCK = 'breadcrumbs';

    /**
     * Request param carrying the category a product was opened from.
     */
    private const CATEGORY_PARAM = 'category';

    /**
     * Crumb name core uses for the product, kept identical so a plugin written
     * against either page addresses the same key.
     */
    private const PRODUCT_CRUMB = 'product';

    /**
     * @var CatalogHelper
     */
    private $catalogHelper;

    /**
     * @var CollectionFactory
     */
    private $categoryCollectionFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @param Context               $context
     * @param CatalogHelper         $catalogHelper
     * @param CollectionFactory     $categoryCollectionFactory
     * @param StoreManagerInterface $storeManager
     * @param array                 $data
     */
    public function __construct(
        Context $context,
        CatalogHelper $catalogHelper,
        CollectionFactory $categoryCollectionFactory,
        StoreManagerInterface $storeManager,
        array $data = []
    ) {
        $this->catalogHelper = $catalogHelper;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->storeManager = $storeManager;
        parent::__construct($context, $data);
    }

    /**
     * Push home + category path + product into the shared breadcrumb block.
     *
     * The crumb keys mirror Magento\Catalog\Helper\Data::getBreadcrumbPath()
     * exactly — `home`, `category<id>`, `product` — so the PDP and the category
     * page emit the same DOM and components/_breadcrumbs.less styles both from
     * one rule set.
     *
     * `first` and `last` are deliberately NOT passed: Magento\Theme\Block\Html\
     * Breadcrumbs::_toHtml() stamps them onto the ends of whatever list it
     * ends up with, which is what makes the product crumb render as the
     * <strong> the design draws without this class asserting its position.
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        $breadcrumbs = $this->getLayout()->getBlock(self::BREADCRUMBS_BLOCK);
        $product = $this->catalogHelper->getProduct();

        if (!$breadcrumbs instanceof BreadcrumbsBlock || !$product instanceof Product) {
            return parent::_prepareLayout();
        }

        $breadcrumbs->addCrumb(
            'home',
            [
                'label' => __('Home'),
                'title' => __('Go to Home Page'),
                'link' => $this->storeManager->getStore()->getBaseUrl(),
            ]
        );

        foreach ($this->getCategoryPath($product) as $category) {
            $breadcrumbs->addCrumb(
                'category' . $category->getId(),
                [
                    'label' => $category->getName(),
                    'link' => $category->getUrl(),
                ]
            );
        }

        // No link: the template renders a linkless last crumb as <strong>.
        $breadcrumbs->addCrumb(self::PRODUCT_CRUMB, ['label' => $product->getName()]);

        return parent::_prepareLayout();
    }

    /**
     * The category trail, root-most first, with the store's root itself and
     * everything above it dropped.
     *
     * Ancestors are re-read rather than climbed on the model, because their
     * ids are already spelled out in the leaf's `path` column: one `IN (...)`
     * load returns the whole trail with names and request paths attached,
     * where Category::getParentCategories() would cost the same query without
     * the url_rewrite join.
     *
     * Inactive ancestors are dropped, matching core's own
     * Magento\Catalog\Model\ResourceModel\Category::getParentCategories().
     *
     * @param  Product $product
     * @return Category[]
     */
    private function getCategoryPath(Product $product): array
    {
        $leaf = $this->resolveLeafCategory($product);
        if ($leaf === null) {
            return [];
        }

        // getPathInStore() returns leaf-first and stops at the store root.
        $pathIds = array_filter(explode(',', (string)$leaf->getPathInStore()));
        if (!$pathIds) {
            return [];
        }
        $pathIds = array_reverse($pathIds);

        $collection = $this->createCollection()
            ->addIdFilter($pathIds)
            ->addIsActiveFilter()
            ->addNameToResult()
            ->addUrlRewriteToResult();

        $loaded = [];
        foreach ($collection as $category) {
            $loaded[(int)$category->getId()] = $category;
        }

        $path = [];
        foreach ($pathIds as $categoryId) {
            if (isset($loaded[(int)$categoryId])) {
                $path[] = $loaded[(int)$categoryId];
            }
        }

        return $path;
    }

    /**
     * The one category whose trail the crumb draws.
     *
     * Both inputs are session-free on purpose — see the class docblock for why
     * the registry's `current_category` cannot be used here.
     *
     * @param  Product $product
     * @return Category|null
     */
    private function resolveLeafCategory(Product $product): ?Category
    {
        $assignedIds = array_map('intval', (array)$product->getCategoryIds());
        if (!$assignedIds) {
            return null;
        }

        $rootId = (int)$this->storeManager->getStore()->getRootCategoryId();

        $collection = $this->createCollection()
            ->addIdFilter($assignedIds)
            ->addIsActiveFilter()
            // `1/<root>/` — the trailing slash means a root of 5 cannot match
            // a tree under 50, and it excludes the root row itself.
            ->addPathsFilter('1/' . $rootId . '/');

        $requestedId = (int)$this->getRequest()->getParam(self::CATEGORY_PARAM);

        $leaf = null;
        foreach ($collection as $category) {
            // The URL named a category and the product really is in it.
            if ($requestedId > 0 && (int)$category->getId() === $requestedId) {
                return $category;
            }
            if ($this->isDeeper($category, $leaf)) {
                $leaf = $category;
            }
        }

        return $leaf;
    }

    /**
     * Deeper wins; at equal depth the lower id wins, so the answer is the same
     * on every render of this URL and therefore safe to cache.
     *
     * @param  Category      $candidate
     * @param  Category|null $current
     * @return bool
     */
    private function isDeeper(Category $candidate, ?Category $current): bool
    {
        if ($current === null) {
            return true;
        }

        $candidateLevel = (int)$candidate->getLevel();
        $currentLevel = (int)$current->getLevel();

        if ($candidateLevel !== $currentLevel) {
            return $candidateLevel > $currentLevel;
        }

        return (int)$candidate->getId() < (int)$current->getId();
    }

    /**
     * Store id first: addUrlRewriteToResult() reads getStoreId() when it builds
     * the join condition, so setting the store afterwards would join the
     * default store's rewrites onto an Arabic crumb.
     *
     * @return Collection
     */
    private function createCollection(): Collection
    {
        return $this->categoryCollectionFactory->create()
            ->setStoreId((int)$this->storeManager->getStore()->getId());
    }
}
