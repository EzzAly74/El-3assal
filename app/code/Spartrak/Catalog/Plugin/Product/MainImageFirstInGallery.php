<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Plugin\Product;

use Magento\Catalog\Block\Product\View\Gallery;
use Psr\Log\LoggerInterface;

/**
 * Puts the product's main image FIRST in the PDP gallery, so the gallery
 * opens at its beginning: the right-hand thumbnail on the Arabic store, the
 * left-hand one on the English store.
 *
 * ===========================================================================
 * THE REPORTED DEFECT (2026-11-24)
 * ===========================================================================
 * "In the Arabic store view the gallery starts from the left." Measured on
 * /ar/c33-1104-6-45-6-3799.html, the gallery JSON core builds is:
 *
 *     position 1  3799_2.png  isMain false
 *     position 2  3799_3.png  isMain false
 *     position 3  3799_1.png  isMain TRUE   <- the base image
 *
 * mage/gallery/gallery opens on the `isMain` entry (getMainImageIndex). Core
 * orders the strip by gallery POSITION but flags main by the product's base
 * image ROLE, and nothing keeps the two in step — so whenever the base image
 * is not position 1, the gallery opens in the MIDDLE or at the FAR END of its
 * own strip. On the Arabic store, where spartrak_rtl's gallery mixin reverses
 * the order, that far end is the left edge, which is what was reported. The
 * English store has the same defect mirrored (it opened on the right-most
 * thumbnail for this product).
 *
 * ===========================================================================
 * WHY THE MAIN IMAGE MOVES, RATHER THAN THE GALLERY OPENING ON POSITION 1
 * ===========================================================================
 * The base image is the picture the shopper already saw on the listing card
 * that brought them here. Opening the PDP on a different photo would make the
 * product look like a different one. Moving it to the front satisfies both
 * requirements at once: the gallery starts at its beginning AND on the image
 * the merchandiser chose as main. Every other image keeps its relative order.
 *
 * ===========================================================================
 * WHY HERE, SERVER-SIDE, AND NOT IN THE GALLERY JS
 * ===========================================================================
 * Two RequireJS mixins already sit on mage/gallery/gallery (the parent
 * theme's video mixin and spartrak_rtl's reversal). A third that reorders
 * would have to run BEFORE the reversal, and mixin order across themes is not
 * a contract. Fixing the data once, before either theme sees it, keeps the
 * RTL mixin's job to "reverse whatever arrives" and costs one stable sort of
 * a handful of items inside a full-page-cached render.
 *
 * getGalleryImagesJson() is the PDP gallery and nothing else (see
 * WebpGalleryImages for that seam), so no other surface is affected.
 */
class MainImageFirstInGallery
{
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param Gallery $subject
     * @param string $result the JSON core built
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetGalleryImagesJson(Gallery $subject, $result)
    {
        if (!is_string($result) || $result === '') {
            return $result;
        }

        try {
            $items = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $this->logger->warning(
                'Spartrak_Catalog: could not read the gallery JSON to order it, serving it unchanged: '
                . $exception->getMessage()
            );

            return $result;
        }

        if (!is_array($items) || !array_is_list($items)) {
            return $result;
        }

        $mainIndex = $this->mainIndex($items);

        // Already first, or no image flagged main: core's order stands.
        if ($mainIndex === null || $mainIndex === 0) {
            return $result;
        }

        $main = $items[$mainIndex];
        unset($items[$mainIndex]);
        array_unshift($items, $main);

        try {
            return json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            $this->logger->warning(
                'Spartrak_Catalog: could not re-encode the ordered gallery JSON, serving it unchanged: '
                . $exception->getMessage()
            );

            return $result;
        }
    }

    /**
     * @param array<int, mixed> $items
     */
    private function mainIndex(array $items): ?int
    {
        foreach ($items as $index => $item) {
            if (is_array($item) && !empty($item['isMain'])) {
                return $index;
            }
        }

        return null;
    }
}
