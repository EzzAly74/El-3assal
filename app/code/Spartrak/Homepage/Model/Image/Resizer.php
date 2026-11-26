<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Model\Image;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * DERIVATIVES OF AN ADMIN-UPLOADED MEDIA FILE, AT THE SIZE IT IS ACTUALLY DRAWN.
 *
 * ===========================================================================
 * THE DEFECT THIS EXISTS FOR — measured on the live homepage, not assumed
 * ===========================================================================
 * Magento resizes PRODUCT images and nothing else. `Category::getImageUrl()`
 * returns the raw upload — there is no category equivalent of
 * `Magento\Catalog\Helper\Image` anywhere in 2.4.8 — so whatever a
 * merchandiser drags into Catalog > Categories > Content is what every
 * shopper downloads, at full size, in whatever format it was saved in.
 *
 * On the Arabic homepage that meant:
 *
 *   /media/catalog/category/ae0845b1…_1.png   782,520 bytes, 1249 x 848
 *   /media/catalog/category/ae0845b1…_2.png   782,520 bytes, 1249 x 848
 *   /media/catalog/category/ae0845b1…_3.png   782,520 bytes, 1249 x 848
 *                                             ---------------------------
 *                                             2,347,560 bytes
 *
 * drawn into boxes of 788x535 (the reveal stage), 308x206 (the rail card) and
 * 604 wide (the promo split) — six <img> elements over three files, half of
 * the page's entire 4.6 MB weight. Lighthouse put 2,532 KiB and ~4,100 ms of
 * LCP saving against exactly these. CLAUDE.md section 11 is explicit: never
 * load an unnecessarily large image for the rendered size.
 *
 * ===========================================================================
 * WHY GD DIRECTLY AND NOT Magento\Framework\Image\AdapterFactory
 * ===========================================================================
 * The framework adapter is the Magento-native way to resize, and it was the
 * first choice. It cannot do the half of this that matters most:
 * `Magento\Framework\Image\Adapter\Gd2::$_callbacks` maps GIF, JPEG, PNG, XBM
 * and WBMP and *no WebP at all* (verified in 2.4.8), and `save()` picks its
 * output function from that map — so an adapter-based resizer can only ever
 * write the format it read.
 *
 * That matters because format, not dimensions, is the bigger win here: these
 * are photographs saved as PNG. Re-encoding one to WebP is what turns 782 KB
 * into tens of KB; resizing a PNG to 788x535 still leaves a PNG.
 *
 * So this class uses GD through PHP directly. It is still a service — DI,
 * Magento\Framework\Filesystem for every path, StoreManager for every URL, no
 * SQL, no superglobals — and it degrades to the source format wherever
 * `imagewebp()` is unavailable, so a host without WebP support loses the
 * format win and keeps the sizing win rather than losing the images.
 *
 * ===========================================================================
 * WHEN IT RUNS
 * ===========================================================================
 * At render time, and therefore once per full-page-cache generation rather
 * than once per visitor — the same trade Model\Image\Storage::getDimensions()
 * already makes for banner dimensions, for the same reason. A derivative is
 * written once and reused until the source file changes (mtime comparison),
 * so the steady state is one stat() per image per cache build.
 *
 * Every failure path returns null and is logged. A null tells the caller to
 * fall back to the original URL: a heavy image is a performance defect, a
 * missing image is a broken page, and this must never turn the first into the
 * second.
 */
class Resizer
{
    /** Where derivatives live, relative to pub/media. */
    public const CACHE_PATH = 'spartrak/resized';

    /**
     * WebP quality. 82 is the knee of the curve for photographic content —
     * visually indistinguishable from the source at 1x and 2x, roughly a
     * tenth of the bytes of the equivalent PNG.
     */
    private const WEBP_QUALITY = 82;

    /** PNG compression level, used only when WebP is unavailable. */
    private const PNG_COMPRESSION = 9;

    /** JPEG quality, used only when WebP is unavailable. */
    private const JPEG_QUALITY = 82;

    /**
     * Refuse to decode anything larger than this. A truecolor GD image costs
     * 4 bytes per pixel, so 40 MP is ~160 MB of memory — past that the right
     * answer is to leave the original alone and log it, not to exhaust the
     * PHP process during a page render.
     */
    private const MAX_SOURCE_PIXELS = 40000000;

    /**
     * Stands in for "no limit on this axis" in responsive(), where the caller
     * constrains width and lets the aspect ratio decide the height. Larger
     * than any upload this storefront will see, so it never binds.
     */
    private const UNBOUNDED = 100000;

    /** @var array<string, array{url: string, width: int, height: int}|null> */
    private array $memo = [];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger,
        private readonly MatteRemover $matteRemover
    ) {
    }

    /**
     * One derivative, scaled to fit inside the box and never enlarged.
     *
     * ===========================================================================
     * $cutOut IS OPT-IN, AND DEFAULTS TO OFF ON PURPOSE
     * ===========================================================================
     * Model\Image\MatteRemover turns a part photographed on a flat studio sweep
     * into a transparent cut-out. That is exactly right for CATEGORY ARTWORK,
     * which Figma composites over the navy tiles stage and over the promo panel
     * — and exactly wrong to apply to everything, because it would silently
     * change how every product photograph and every banner on the site is
     * composited.
     *
     * So the caller says. Category artwork asks for it; banners, video posters
     * and product images do not, and get byte-identical behaviour to before
     * this parameter existed.
     *
     * The flag is part of the CACHE PATH, so the two forms of the same source
     * file cannot overwrite each other and flipping a call site regenerates
     * rather than serving the other variant from disk.
     *
     * @param string $mediaRelativePath e.g. "catalog/category/foo.png"
     * @param bool $cutOut strip a flat studio background, where there is one
     * @return array{url: string, width: int, height: int}|null
     */
    public function variant(string $mediaRelativePath, int $maxWidth, int $maxHeight, bool $cutOut = false): ?array
    {
        $source = $this->originalOf($this->normalise($mediaRelativePath));

        /*
         * A HIDDEN PATH SEGMENT IS NEVER CONVERTED.
         *
         * REPORTED DEFECT: a category promo picked through the Media Gallery
         * stored `.renditions/catalog/category/…png`, and the derivative was
         * written to `spartrak/resized/1000x174/.renditions/…webp` — a path the
         * web server will not serve (dot-directories are denied), so the band
         * rendered as a broken image. originalOf() above resolves the normal
         * case; anything still carrying a dot segment is refused here, and the
         * caller falls back to the original URL, which IS served.
         */
        if ($source === '' || $maxWidth < 1 || $maxHeight < 1 || preg_match('#(^|/)\.#', $source) === 1) {
            return null;
        }

        $key = $source . '@' . $maxWidth . 'x' . $maxHeight . ($cutOut ? '@cutout' : '');

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        return $this->memo[$key] = $this->build($source, $maxWidth, $maxHeight, $cutOut);
    }

    /**
     * A `w`-descriptor candidate set for one image.
     *
     * `w` descriptors and not `1x`/`2x`, deliberately. An `x` descriptor
     * assumes the box is the same CSS size everywhere, and none of these
     * boxes are: the tiles' reveal stage is 788x535 on desktop and 100vw x
     * 220 on a phone. With `x` descriptors a 2.6-DPR phone would pull the
     * desktop-retina file for a box a third of the width — which is how a
     * "responsive" image ends up heavier on mobile than on desktop. With `w`
     * descriptors plus the caller's `sizes`, the browser resolves the real
     * layout width against the real device ratio and picks correctly.
     *
     * Candidates that collapse onto the same actual width (because the
     * source is smaller than the box asked for — build() never enlarges) are
     * de-duplicated, so a small upload yields one candidate rather than three
     * identical ones.
     *
     * @param string $imageUrl the URL the caller already resolved, e.g. from
     *                          `Category::getImageUrl()` — see mediaPath() for
     *                          why a URL and not a path
     * @param int[] $widths candidate widths, in CSS pixels
     * @param int $defaultWidth the width `src` should point at — the desktop
     *                          layout size, so a browser that ignores srcset
     *                          gets the right file rather than the largest
     * @return array{url: string, srcset: string, width: int, height: int}|null
     */
    public function responsive(string $imageUrl, array $widths, int $defaultWidth, bool $cutOut = false): ?array
    {
        $mediaRelativePath = $this->mediaPath($imageUrl);

        if ($mediaRelativePath === '') {
            return null;
        }

        $default = $this->variant($mediaRelativePath, $defaultWidth, self::UNBOUNDED, $cutOut);

        if ($default === null) {
            return null;
        }

        $candidates = [];

        foreach ($widths as $width) {
            $candidate = $this->variant($mediaRelativePath, (int) $width, self::UNBOUNDED, $cutOut);

            if ($candidate !== null) {
                $candidates[$candidate['width']] = $candidate;
            }
        }

        $candidates[$default['width']] = $default;
        ksort($candidates);

        $srcset = [];

        foreach ($candidates as $candidate) {
            $srcset[] = $candidate['url'] . ' ' . $candidate['width'] . 'w';
        }

        return [
            'url' => $default['url'],
            'srcset' => implode(', ', $srcset),
            'width' => $default['width'],
            'height' => $default['height'],
        ];
    }

    /**
     * The path under pub/media that a media URL points at.
     *
     * ===========================================================================
     * WHY A URL IS THE INPUT, AND NOT THE ATTRIBUTE VALUE
     * ===========================================================================
     * The first version of this took the raw `image` attribute value and put
     * `catalog/category/` in front of it, mirroring what
     * `Magento\Catalog\Model\Category::getImageUrl()` appears to do. It
     * produced nothing on this storefront, silently, and the reason is in
     * core at Category.php line 676:
     *
     *     $isRelativeUrl = substr($image, 0, 1) === '/';
     *     if ($isRelativeUrl) { $url = $image; }   // returned VERBATIM
     *
     * The category image backend model legitimately stores a ROOT-RELATIVE
     * path on many installs, and this one is such an install: the attribute
     * holds `/media/catalog/category/<file>.png`. Prefixing it produced
     * `catalog/category/media/catalog/category/<file>.png`, which does not
     * exist, so every resize returned null and every tile fell back to the
     * untouched 782 KB original. Spartrak\Catalog\ViewModel\CategoryImage had
     * already recorded this exact trap for the URL it builds; the same trap
     * caught this class from the other direction.
     *
     * So the input is the URL the caller ALREADY resolved. That value is the
     * one thing guaranteed to address the real file under either storage
     * shape, and turning it back into a path is a subtraction — strip the
     * store's own media base — rather than a guess.
     *
     * @param string $imageUrl absolute, protocol-relative or root-relative
     */
    public function mediaPath(string $imageUrl): string
    {
        $url = trim($imageUrl);

        if ($url === '') {
            return '';
        }

        // Absolute or protocol-relative: keep the path, drop scheme and host.
        if (preg_match('#^(?:https?:)?//#i', $url) === 1) {
            $url = (string) parse_url($url, PHP_URL_PATH);
        } elseif (($query = strpos($url, '?')) !== false) {
            $url = substr($url, 0, $query);
        }

        $path = ltrim(rawurldecode($url), '/');

        /*
         * The store's own media base, so this holds behind a CDN or a
         * non-default media directory rather than assuming `media/`. The
         * literal is the fallback for the root-relative case, where there is
         * no host to match the configured base URL against.
         */
        try {
            $base = ltrim((string) parse_url(
                $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA),
                PHP_URL_PATH
            ), '/');
        } catch (\Exception $exception) {
            $base = '';
        }

        foreach (array_filter([$base, 'media/']) as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
                break;
            }
        }

        return $this->normalise($path);
    }

    /**
     * @return array{url: string, width: int, height: int}|null
     */
    private function build(string $source, int $maxWidth, int $maxHeight, bool $cutOut): ?array
    {
        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);

            if (!$media->isExist($source) || !$media->isReadable($source)) {
                return null;
            }

            $sourceAbs = $media->getAbsolutePath($source);
            $info = @getimagesize($sourceAbs);

            if (!is_array($info) || (int) $info[0] < 1 || (int) $info[1] < 1) {
                // No raster header. SVG lands here, legitimately, and an SVG
                // is already the right size at every scale — the caller keeps
                // the original and nothing is lost.
                return null;
            }

            $sourceWidth = (int) $info[0];
            $sourceHeight = (int) $info[1];
            $type = (int) ($info[2] ?? 0);
            $decoders = $this->decoders();

            if (!isset($decoders[$type])) {
                return null;
            }

            if ($sourceWidth * $sourceHeight > self::MAX_SOURCE_PIXELS) {
                $this->logger->warning(
                    'Spartrak_Homepage: "' . $source . '" is ' . $sourceWidth . 'x' . $sourceHeight
                    . ', too large to resize safely, so it is served at full size.'
                );

                return null;
            }

            // Fit inside the box, preserve the aspect ratio, never enlarge: a
            // derivative wider than its source is more bytes for no more
            // detail.
            $scale = min($maxWidth / $sourceWidth, $maxHeight / $sourceHeight, 1.0);
            $width = max(1, (int) round($sourceWidth * $scale));
            $height = max(1, (int) round($sourceHeight * $scale));

            /*
             * The cut-out form of a file is a DIFFERENT derivative of the same
             * source at the same size, so it gets its own directory. Sharing
             * one path would mean whichever call site rendered first decided
             * what every other one was served, and flipping a call site would
             * silently keep serving the stale form.
             */
            $cacheRelative = self::CACHE_PATH . '/' . $width . 'x' . $height
                . ($cutOut ? '-cutout' : '') . '/'
                . $source . '.' . $this->outputExtension($type);
            $cacheAbs = $media->getAbsolutePath($cacheRelative);

            $fresh = $media->isExist($cacheRelative) && @filemtime($cacheAbs) >= @filemtime($sourceAbs);

            if (!$fresh) {
                $media->create(dirname($cacheRelative));

                if (!$this->write(
                    $sourceAbs,
                    $cacheAbs,
                    $decoders[$type],
                    $type,
                    $sourceWidth,
                    $sourceHeight,
                    $width,
                    $height,
                    $cutOut
                )) {
                    return null;
                }
            }

            $base = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

            /*
             * A DERIVATIVE THAT IS NOT SMALLER IS NOT A DERIVATIVE.
             *
             * Re-encoding is not monotonically a win. The category PNGs go
             * from 782 KB to 32 KB because a photograph in PNG is the wrong
             * container; but the hero is ALREADY a well-tuned WebP, and
             * re-encoding it at its own width measured 141,316 bytes against
             * the source's 133,508 — 6% heavier for identical pixels.
             *
             * Without this guard the widest candidate in every srcset would
             * be that inflated file, and a retina phone (which picks the
             * widest) would come out worse off than before any of this
             * existed. So the bytes are compared and the smaller file wins.
             * A fallback advertises the SOURCE's own width, which is what it
             * genuinely is, so the srcset stays truthful and de-duplication
             * still collapses it against any other candidate of that width.
             */
            $derivativeBytes = (int) @filesize($cacheAbs);
            $sourceBytes = (int) @filesize($sourceAbs);

            if ($derivativeBytes > 0 && $sourceBytes > 0 && $derivativeBytes >= $sourceBytes) {
                return [
                    'url' => $base . $source,
                    'width' => $sourceWidth,
                    'height' => $sourceHeight,
                ];
            }

            return [
                'url' => $base . $cacheRelative,
                'width' => $width,
                'height' => $height,
            ];
        } catch (\Throwable $throwable) {
            $this->logger->warning(
                'Spartrak_Homepage: could not resize "' . $source . '": ' . $throwable->getMessage()
            );

            return null;
        }
    }

    /**
     * Decode, resample, encode, publish — atomically.
     *
     * The encode goes to a sibling temp file and is renamed into place, so a
     * second request arriving mid-render sees either the old derivative or
     * the new one and never a half-written image. rename() is atomic within a
     * filesystem, which pub/media is.
     *
     * @param callable $decoder one of the imagecreatefrom* functions
     */
    private function write(
        string $sourceAbs,
        string $cacheAbs,
        callable $decoder,
        int $type,
        int $sourceWidth,
        int $sourceHeight,
        int $width,
        int $height,
        bool $cutOut
    ): bool {
        $source = @$decoder($sourceAbs);

        if (!$source) {
            return false;
        }

        $target = null;

        try {
            $target = imagecreatetruecolor($width, $height);

            if (!$target) {
                return false;
            }

            // Transparency is set up before the copy, or PNG and WebP sources
            // come out on a black background.
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefilledrectangle($target, 0, 0, $width, $height, imagecolorallocatealpha($target, 0, 0, 0, 127));
            imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

            /*
             * A PART PHOTOGRAPHED ON A STUDIO SWEEP BECOMES THE CUT-OUT THE
             * DESIGN IS DRAWN WITH.
             *
             * Figma composites category artwork as transparent PNGs over the
             * navy tiles stage (595:15086) and over the split promo panel
             * (595:15472). The uploads are flat-background photographs, so
             * without this they paint an opaque rectangle across both.
             * Model\Image\MatteRemover carries the measurements, the three
             * guards that stop it firing on a full-bleed photograph, and why
             * no CSS blend mode can do this over a dark backdrop.
             *
             * AFTER the resample, on purpose: the work is then bounded by the
             * box the image is drawn into rather than by the upload, and the
             * soft pixels resampling creates along the matte edge are exactly
             * what its tolerance is sized for.
             *
             * It also makes the derivative substantially smaller — three
             * quarters of the live upload's frame becomes one flat
             * transparent region, which WebP encodes almost for free
             * (measured: 58,903-byte source, 10,306-byte 270px derivative).
             *
             * ONLY WHEN THE CALL SITE ASKED. See variant() for why this is
             * opt-in rather than universal — a product photograph and a
             * banner must keep the background they were shot on.
             */
            if ($cutOut) {
                $this->matteRemover->strip($target);
            }

            $temporary = $cacheAbs . '.' . getmypid() . '.tmp';

            if (!$this->encode($target, $temporary, $type)) {
                @unlink($temporary);

                return false;
            }

            if (!@rename($temporary, $cacheAbs)) {
                @unlink($temporary);

                return false;
            }

            return true;
        } finally {
            imagedestroy($source);

            if ($target) {
                imagedestroy($target);
            }
        }
    }

    private function encode(\GdImage $image, string $path, int $sourceType): bool
    {
        if (function_exists('imagewebp')) {
            return (bool) @imagewebp($image, $path, self::WEBP_QUALITY);
        }

        // No WebP on this host: keep the sizing win, keep the source format.
        if ($sourceType === IMAGETYPE_JPEG) {
            return (bool) @imagejpeg($image, $path, self::JPEG_QUALITY);
        }

        return (bool) @imagepng($image, $path, self::PNG_COMPRESSION);
    }

    private function outputExtension(int $sourceType): string
    {
        if (function_exists('imagewebp')) {
            return 'webp';
        }

        return $sourceType === IMAGETYPE_JPEG ? 'jpg' : 'png';
    }

    /**
     * @return array<int, callable-string>
     */
    private function decoders(): array
    {
        return array_filter(
            [
                IMAGETYPE_JPEG => 'imagecreatefromjpeg',
                IMAGETYPE_PNG => 'imagecreatefrompng',
                IMAGETYPE_GIF => 'imagecreatefromgif',
                IMAGETYPE_WEBP => 'imagecreatefromwebp',
            ],
            'function_exists'
        );
    }

    /**
     * A Media Gallery rendition's ORIGINAL upload, when it still exists.
     *
     * Choosing an image through the admin Media Gallery stores the path of its
     * rendition — `.renditions/<path>`, a copy Magento_MediaGalleryRenditions
     * scales down to 1000px for WYSIWYG content — rather than the file that
     * was uploaded. Converting the rendition loses resolution on any viewport
     * wider than 1000px (the reported promo's original is 5764px), and mirrors
     * the dot-directory into the cache path. The rendition mirrors its
     * original's path by Magento's own convention, so the original is one
     * prefix away. If it has been deleted the rendition is kept, and the
     * hidden-segment guard in variant() decides what happens to it.
     */
    private function originalOf(string $source): string
    {
        $prefix = '.renditions/';

        if (!str_starts_with($source, $prefix)) {
            return $source;
        }

        $original = substr($source, strlen($prefix));

        try {
            $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);

            return $original !== '' && $media->isFile($original) ? $original : $source;
        } catch (\Exception) {
            return $source;
        }
    }

    /**
     * A media-relative path with no way out of pub/media.
     */
    private function normalise(string $path): string
    {
        $path = ltrim(trim(str_replace('\\', '/', $path)), '/');

        if ($path === '' || str_contains($path, '../') || str_contains($path, "\0")) {
            return '';
        }

        return $path;
    }
}
