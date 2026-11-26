<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\File\Uploader;
use Magento\Framework\Filesystem;

/**
 * Puts an uploaded photo into pub/media/catalog/product ONCE, where the
 * product gallery keeps its images, and says the path products point to.
 *
 * Magento's product import copies a photo for every product (well, for every
 * batch of rows) that uses it, so one photo on 600 products became dozens of
 * files on disk — and as many resized copies on the storefront. Here a photo
 * is stored once per upload and every product that shows it points to that
 * one file, so the storefront also resizes it once.
 *
 * Same dispersion folders as Magento ("/p/i/piston.webp"). A file of the same
 * name that is the SAME image is reused; one that is a different image is
 * never overwritten — the new photo gets the next free name ("piston_1.webp"),
 * as Magento's own uploader does.
 *
 * Stored under the extension of the image it contains (PhotoRules::storedName()):
 * a JPEG uploaded as "9046_1.png" becomes "/9/0/9046_1.jpg".
 */
class PhotoStore
{
    private const BASE = 'catalog/product';

    /** @var array<string, string> absolute source => stored path, within one request */
    private array $stored = [];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly PhotoRules $rules
    ) {
    }

    /**
     * @param string $absoluteSource the photo, already checked (PhotoFile), in the upload batch
     * @param string $fileName its plain name (PhotoRules), as uploaded
     * @return string the stored path, as the gallery records it: "/p/i/piston.webp"
     */
    public function store(string $absoluteSource, string $fileName): string
    {
        if (isset($this->stored[$absoluteSource])) {
            return $this->stored[$absoluteSource];
        }

        // The header only: a few bytes, whatever the photo's size.
        $info = getimagesize($absoluteSource);
        $fileName = $this->rules->storedName($fileName, is_array($info) ? (int) $info[2] : IMAGETYPE_UNKNOWN);
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $dispersion = Uploader::getDispersionPath($fileName);
        $folder = self::BASE . $dispersion;
        $media->create($folder);

        $info = pathinfo($fileName);
        $hash = hash_file('sha256', $absoluteSource);

        for ($n = 0;; $n++) {
            $name = $n === 0 ? $fileName : $info['filename'] . '_' . $n . '.' . $info['extension'];
            $target = $folder . '/' . $name;

            if (!$media->isExist($target)) {
                $media->getDriver()->copy($absoluteSource, $media->getAbsolutePath($target));
                break;
            }

            if (hash_file('sha256', $media->getAbsolutePath($target)) === $hash) {
                break;
            }
        }

        return $this->stored[$absoluteSource] = $dispersion . '/' . $name;
    }
}
