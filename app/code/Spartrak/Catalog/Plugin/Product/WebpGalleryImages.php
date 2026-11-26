<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Plugin\Product;

use Magento\Catalog\Block\Product\View\Gallery;
use Psr\Log\LoggerInterface;
use Spartrak\Homepage\Model\Image\Resizer;

/**
 * Serves the PDP gallery as WebP instead of whatever the merchandiser uploaded.
 *
 * ===========================================================================
 * THE REPORTED DEFECT, AND THE MEASUREMENT BEHIND IT
 * ===========================================================================
 * "product page is little slow after adding the images."
 *
 * MEASURED on /ar/sp-9069.html, 1264px viewport, cold cache:
 *
 *     catalog/product/cache/<hash>/o/i/oil-cooler.png
 *         650 x 650, image/png, 519 KB, 688 ms
 *     every other image on the page combined          ~232 KB
 *
 * One product photograph is 69% of the page's image weight, and it is the
 * element the shopper is waiting to see. As WebP at the same 650x650 it is
 * roughly 25-40 KB — the same measurement Model\Image\Resizer's own header
 * records for the category artwork it already converts (781,589 -> 31,766).
 *
 * ===========================================================================
 * WHY MAGENTO DOES NOT ALREADY DO THIS
 * ===========================================================================
 * Magento DOES resize product images — that URL is already a cache entry at
 * the configured `product_page_image_medium` size. What it will not do is
 * change the FORMAT: Magento\Catalog\Model\Product\Image writes the cache file
 * with the source's own extension, and Magento\Framework\Image\Adapter\Gd2
 * picks its encoder from a private IMAGETYPE map that has no WebP in it at
 * all on 2.4.8.
 *
 * So a photograph uploaded as PNG stays a PNG forever, at roughly fifteen
 * times the bytes of the same picture as WebP. Spartrak_MediaWebp widened the
 * adapter so WebP can be UPLOADED and processed; it does not convert what is
 * already there, and re-uploading 8,900 products is not a fix.
 *
 * ===========================================================================
 * WHY THIS SEAM, AND WHY NOT THE URL LAYER
 * ===========================================================================
 * The obvious-looking place is Magento\Catalog\Model\View\Asset\Image::getUrl(),
 * which every product image on the site goes through. That is exactly why it
 * is the wrong place: the same method feeds order-confirmation emails and PDF
 * documents, and WebP in an email reaches Outlook desktop as a broken image.
 * A change there cannot distinguish the storefront from the mail queue.
 *
 * getGalleryImagesJson() is the PDP gallery and nothing else. It is the block
 * method Porto's gallery.phtml hands to the Fotorama widget, and the widget
 * builds both the pre-boot `.gallery-placeholder__image` and the
 * `.fotorama__img` from it — so rewriting it once covers every <img> the
 * gallery ever creates, including the fullscreen view, and touches no other
 * surface.
 *
 * ===========================================================================
 * IT CANNOT BREAK AN IMAGE
 * ===========================================================================
 * Every URL is rewritten only if the Resizer returns a real derivative, and
 * the Resizer already refuses in each of the ways that matter: a file it
 * cannot find (the `/static/` placeholder), a remote URL (an external video
 * thumbnail), a format GD cannot decode, a host with no imagewebp(), or a
 * derivative that came out no smaller than the source. Every one of those
 * returns null and the original URL is kept.
 *
 * DIMENSIONS ARE NOT TOUCHED. The box handed to the Resizer is deliberately
 * larger than any upload, and Resizer::build() never enlarges — so the scale
 * resolves to 1.0 and the derivative is the same picture at the same pixel
 * size, re-encoded. This changes bytes and nothing else, which is what keeps
 * it safe to apply to the zoom and fullscreen sources as well.
 *
 * `false` for the cut-out flag, explicitly: a product photograph keeps the
 * background it was shot on. Only category artwork asks to be cut out, for
 * the reasons Model\Image\MatteRemover sets out.
 */
class WebpGalleryImages
{
    /**
     * The three URL keys core puts on every gallery item.
     *
     * `full` is included because it is what the zoom and the fullscreen view
     * load, and on this catalogue it is the largest file of the three — the
     * one most worth converting, even though it is fetched later than the
     * others.
     */
    private const URL_KEYS = ['thumb', 'img', 'full'];

    /**
     * Stands in for "do not constrain". Resizer::build() clamps the scale at
     * 1.0, so a box this size means "same dimensions, new encoding".
     */
    private const UNCONSTRAINED = 100000;

    public function __construct(
        private readonly Resizer $resizer,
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
            // Core's own output, so this should not happen — but a gallery
            // that renders is worth more than a gallery that is small.
            $this->logger->warning(
                'Spartrak_Catalog: could not read the gallery JSON, serving it unchanged: '
                . $exception->getMessage()
            );

            return $result;
        }

        if (!is_array($items) || $items === []) {
            return $result;
        }

        $changed = false;

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            foreach (self::URL_KEYS as $key) {
                $url = $item[$key] ?? null;

                if (!is_string($url) || $url === '') {
                    continue;
                }

                $webp = $this->toWebp($url);

                if ($webp !== null && $webp !== $url) {
                    $items[$index][$key] = $webp;
                    $changed = true;
                }
            }
        }

        if (!$changed) {
            return $result;
        }

        try {
            return json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            $this->logger->warning(
                'Spartrak_Catalog: could not re-encode the gallery JSON, serving it unchanged: '
                . $exception->getMessage()
            );

            return $result;
        }
    }

    /**
     * The WebP twin of one media URL, or null to keep the original.
     */
    private function toWebp(string $url): ?string
    {
        $path = $this->resizer->mediaPath($url);

        if ($path === '') {
            // Not under pub/media: the static placeholder, or a remote video
            // thumbnail. Both are correct as they are.
            return null;
        }

        $variant = $this->resizer->variant($path, self::UNCONSTRAINED, self::UNCONSTRAINED, false);

        return $variant === null ? null : $variant['url'];
    }
}
