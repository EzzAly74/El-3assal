<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Backend\Model\Image\UploadResizeConfigInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\App\Area;
use Magento\Framework\View\ConfigInterface as ViewConfig;
use Magento\Theme\Model\Config\Customization as ThemeCustomization;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory as ThemeCollectionFactory;

/**
 * Which photos are accepted, and how big they are kept — every number comes
 * from the store's own configuration, none is chosen here.
 *
 *   LARGEST KEPT: Stores > Configuration > Advanced > System > Images Upload
 *     Configuration (max width / height, "Enable Frontend Resize"). It is the
 *     limit Magento's own product-form upload already applies, so a photo
 *     brought in by sheet is kept exactly as large as one uploaded by hand.
 *   SMALLEST SHARP: the largest fixed size any storefront theme in use
 *     renders a catalogue image at (etc/view.xml — 650×650 for the product
 *     page in Porto, which Spartrak inherits), read the way core's
 *     catalog:images:resize reads it. A smaller photo is accepted but
 *     flagged: Magento would upscale it, and it would look soft.
 *
 * Formats: JPEG, PNG and WebP (Spartrak_MediaWebp makes WebP work through the
 * whole catalogue image pipeline). GIF is left out on purpose: no product
 * photo needs it, and an animated one would only add weight.
 */
class PhotoRules
{
    /** Extension => the image type it must actually contain (getimagesize). */
    public const TYPES = [
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG,
        'webp' => IMAGETYPE_WEBP,
    ];

    /** The extension a photo is stored under, by the image type it actually contains. */
    private const STORED_EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    /**
     * Plain Latin names only. Magento's import rewrites any other character
     * in a stored file name, so "بستم 1.jpg" would not stay findable by the
     * name the sheet gives it. No folders, ever.
     */
    private const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.(jpe?g|png|webp)$/i';

    private ?int $smallestSharp = null;

    public function __construct(
        private readonly UploadResizeConfigInterface $resizeConfig,
        private readonly ViewConfig $viewConfig,
        private readonly ThemeCustomization $themeCustomization,
        private readonly ThemeCollectionFactory $themeCollectionFactory
    ) {
    }

    public function isAcceptedName(string $fileName): bool
    {
        return preg_match(self::NAME_PATTERN, $fileName) === 1;
    }

    public function extension(string $fileName): string
    {
        return strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    }

    /**
     * The name a photo is stored under: its own, unless its extension names
     * another type than the image it contains — "9046_1.png" holding a JPEG
     * is stored as "9046_1.jpg". Magento's image adapter takes the type from
     * the bytes, so a wrong extension would follow the photo into every
     * resized copy and be served with the wrong Content-Type.
     */
    public function storedName(string $fileName, int $imageType): string
    {
        $extension = self::STORED_EXTENSIONS[$imageType] ?? null;

        if ($extension === null || (self::TYPES[$this->extension($fileName)] ?? null) === $imageType) {
            return $fileName;
        }

        return pathinfo($fileName, PATHINFO_FILENAME) . '.' . $extension;
    }

    /**
     * @return array{0: int, 1: int}|null [width, height] a photo is scaled down to fit, or null to keep it as it is
     */
    public function largestKept(): ?array
    {
        if (!$this->resizeConfig->isResizeEnabled()) {
            return null;
        }

        return [$this->resizeConfig->getMaxWidth(), $this->resizeConfig->getMaxHeight()];
    }

    /**
     * The longest side, in pixels, at which a storefront theme in use shows a
     * catalogue image; 0 when no theme declares a size.
     */
    public function smallestSharp(): int
    {
        if ($this->smallestSharp !== null) {
            return $this->smallestSharp;
        }

        $largest = 0;
        $themeIds = array_keys($this->themeCustomization->getStoresByThemes());

        foreach ($this->themeCollectionFactory->create()->loadRegisteredThemes() as $theme) {
            if (!in_array($theme->getId(), $themeIds) && !in_array($theme->getCode(), $themeIds, true)) {
                continue;
            }

            $images = $this->viewConfig
                ->getViewConfig(['area' => Area::AREA_FRONTEND, 'themeModel' => $theme])
                ->getMediaEntities('Magento_Catalog', ImageHelper::MEDIA_TYPE_CONFIG_NODE);

            foreach ($images as $image) {
                $largest = max($largest, (int) ($image['width'] ?? 0), (int) ($image['height'] ?? 0));
            }
        }

        return $this->smallestSharp = $largest;
    }
}
