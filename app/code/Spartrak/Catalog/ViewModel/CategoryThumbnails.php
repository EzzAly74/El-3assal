<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\Data\Tree\Node;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;
use Spartrak\Homepage\Model\Image\Resizer;

/**
 * The 64x64 artwork on a mega-menu category tile (Figma 705:31237
 * "Card - Category Navbar", image container 705:31238).
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * "category images in megamenu not rendered."
 *
 * They never were. Magento_Theme::html/topmenu.phtml emitted an empty
 * `<span class="…__flyout-tile-image">` for every tile and said so in its own
 * header: "no per-tile category image is fetched, for the same N+1 reason …
 * each tile shows Figma's own bg/field placeholder box". That was the right
 * call while every category was imageless — a grey plate is a state Figma
 * itself draws. Now that the catalogue has artwork on every category, the
 * placeholder is simply wrong: 704:26367 renders a photograph in each of
 * those boxes.
 *
 * ===========================================================================
 * THE N+1 THE OLD NOTE WAS AVOIDING, AND HOW THIS AVOIDS IT PROPERLY
 * ===========================================================================
 * Magento\Catalog\Plugin\Block\Topmenu builds the menu tree from a flat
 * query and puts only id, name and url on each node. Reaching an image from
 * a node therefore means loading the category — and the browse panel renders
 * every L1 panel at once, so that is one `Category::load()` per tile, well
 * over a hundred on this catalogue, inside a block that renders on every
 * page.
 *
 * So nothing here loads a category one at a time:
 *
 *   prime()   walks the tree ONCE, collects every id the panel will draw,
 *             and fetches them in a SINGLE EAV collection that selects one
 *             attribute — `image`. No name, no url, no description: the tree
 *             node already carries those, and every extra attribute is
 *             another join.
 *   get()     is then an array lookup plus a memoised Resizer call.
 *
 * The block is declared `ttl="3600"`, so in the steady state this runs once
 * per hour per store rather than once per request.
 *
 * ===========================================================================
 * WHY THE DERIVATIVES ARE CHEAP HERE
 * ===========================================================================
 * The tile is 64x64. Spartrak_Homepage's Resizer produces a 64px and a 128px
 * WebP from whatever the admin uploaded, so a tile costs ~1-2 KB instead of
 * the raw upload, and a panel of a hundred tiles is a few hundred KB rather
 * than tens of megabytes. Derivatives are written once and reused until the
 * source changes, so the encode cost lands on one cache build.
 *
 * Spartrak_Homepage is NOT sequenced from this module's module.xml, and must
 * not be — see the long note there: Spartrak_Homepage already sequences after
 * Spartrak_Catalog, so the reverse edge is a cycle Magento rejects outright.
 * A constructor type-hint needs no sequence; it is resolved by the autoloader
 * and by DI at runtime. This is the same arrangement Block\Category
 * \QuickSearch already has with that module's ViewModel\CascadeOptions.
 */
class CategoryThumbnails implements ArgumentInterface
{
    /**
     * ONE derivative, at 2x the 64x64 box Figma draws (705:31238).
     *
     * ===========================================================================
     * WHY NOT A srcset
     * ===========================================================================
     * Every other image on this storefront gets a `w`-descriptor candidate set,
     * and that is right where the box changes size between breakpoints. This one
     * does not: it is 64x64 at every viewport, so the only variable left is the
     * device pixel ratio — and at this size the whole argument is worth about a
     * kilobyte per tile.
     *
     * Against that, MEASURED on the live homepage: the mega panel renders 482
     * tiles. A `srcset="… 64w, … 128w" sizes="64px"` pair is ~120 bytes of
     * attribute plus a second ~100-character URL, i.e. roughly 100 KB of extra
     * HTML on EVERY page of the site, for a decorative 64px thumbnail — and a
     * second derivative to encode for every category in the catalogue.
     *
     * So a single 128px file serves both: a 1x screen downloads about 1.5 KB
     * more than it strictly needs, and a 2x screen is sharp. That is the trade
     * CLAUDE.md section 13 asks for — fewer bytes, fewer requests, less DOM —
     * and it is the opposite call from the tiles rail only because the box here
     * is fixed and tiny.
     */
    private const WIDTH = 128;

    /**
     * The prefix Magento\Catalog\Plugin\Block\Topmenu puts on every category
     * node id. Written out rather than imported because the plugin builds it
     * inline and exposes no constant for it.
     */
    private const NODE_PREFIX = 'category-node-';

    /** @var array<int, string> category id => image URL, '' when it has none */
    private array $imageUrls = [];

    /** @var array<int, string|null> category id => thumbnail URL */
    private array $resolved = [];

    private bool $primed = false;

    public function __construct(
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly Resizer $resizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Fetch the artwork for every category in this menu tree, in one query.
     *
     * Call once, before rendering. Calling it again is a no-op: the panel and
     * the per-category flyouts are built from the same tree, so the second
     * caller would ask for the same ids.
     */
    public function prime(?Node $root): void
    {
        if ($this->primed) {
            return;
        }

        $this->primed = true;

        if ($root === null) {
            return;
        }

        $ids = [];
        $this->collectIds($root, $ids);

        if ($ids === []) {
            return;
        }

        try {
            $collection = $this->categoryCollectionFactory->create();
            // ONE attribute. `image` is the only thing a tile needs that the
            // tree node does not already carry.
            $collection->addAttributeToSelect('image');
            $collection->addFieldToFilter('entity_id', ['in' => array_keys($ids)]);

            /** @var Category $category */
            foreach ($collection as $category) {
                $this->imageUrls[(int) $category->getId()] = (string) ($category->getImageUrl() ?: '');
            }
        } catch (\Throwable $throwable) {
            // A menu without pictures is a working menu. A menu that throws
            // is a blank header on every page of the site.
            $this->logger->warning(
                'Spartrak_Catalog: could not load mega-menu category images: ' . $throwable->getMessage()
            );
        }
    }

    /**
     * The tile artwork URL for one menu node, or null when there is none.
     *
     * Null is a real, expected answer — a category with no image set, or an
     * upload the Resizer could not read — and the template draws Figma's own
     * empty plate for it rather than a broken image.
     *
     * ROOT-RELATIVE, not absolute. The scheme and host are ~30 characters that
     * the browser resolves identically either way, and this URL is emitted 482
     * times on every page: dropping them is ~14 KB of HTML per request for no
     * behavioural difference. It also keeps the markup portable between the
     * http/https and staging/production hostnames the full-page cache stores
     * one copy of.
     */
    public function get(?Node $node): ?string
    {
        $id = $this->nodeCategoryId($node);

        if ($id === null) {
            return null;
        }

        if (array_key_exists($id, $this->resolved)) {
            return $this->resolved[$id];
        }

        $url = $this->imageUrls[$id] ?? '';

        if ($url === '') {
            return $this->resolved[$id] = null;
        }

        /*
         * UNBOUNDED on the height axis, like every other caller: the box is
         * square but the artwork is not, and `object-fit: contain` in the CSS
         * is what fits it. Constraining the height here would produce a
         * derivative scaled to the wrong axis for a landscape part.
         *
         * The Resizer memoises per path+box, and this memoises per category
         * id — so the 482 tiles resolve to one resize per category that
         * actually has an image, however many times it appears in the tree.
         */
        // `true` = cut out the flat studio sweep. Figma 704:26367 draws each
        // part sitting ON the bg/field plate, not inside a second lighter
        // rectangle of its own — see Spartrak\Homepage\Model\Image\MatteRemover.
        $variant = $this->resizer->variant($this->resizer->mediaPath($url), self::WIDTH, self::WIDTH * 4, true);

        return $this->resolved[$id] = $variant === null
            ? $url
            : $this->rootRelative($variant['url']);
    }

    /**
     * Strip scheme and host from a media URL, leaving `/media/...`.
     */
    private function rootRelative(string $url): string
    {
        if (preg_match('#^(?:https?:)?//#i', $url) !== 1) {
            return $url;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        return $path !== '' ? $path : $url;
    }

    /**
     * Every category id under this node, including the node itself.
     *
     * Iterative rather than recursive: the tree is shallow here, but a
     * malformed tree should not be able to exhaust the stack inside a header
     * that renders on every page.
     *
     * @param array<int, true> $ids out
     */
    private function collectIds(Node $root, array &$ids): void
    {
        $queue = [$root];

        while ($queue !== []) {
            /** @var Node $node */
            $node = array_pop($queue);

            $id = $this->nodeCategoryId($node);

            if ($id !== null) {
                $ids[$id] = true;
            }

            foreach ($node->getChildren() as $child) {
                $queue[] = $child;
            }
        }
    }

    /**
     * The numeric category id behind a `category-node-123` tree node.
     */
    private function nodeCategoryId(?Node $node): ?int
    {
        if ($node === null) {
            return null;
        }

        $nodeId = (string) $node->getId();

        if (!str_starts_with($nodeId, self::NODE_PREFIX)) {
            // The tree's own root, and any node a third-party module added
            // that is not a category. Not an error.
            return null;
        }

        $id = (int) substr($nodeId, strlen(self::NODE_PREFIX));

        return $id > 0 ? $id : null;
    }
}
