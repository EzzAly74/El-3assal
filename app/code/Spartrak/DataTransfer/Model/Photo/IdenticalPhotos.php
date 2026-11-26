<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

/**
 * Which uploaded photos a product ALREADY HAS — the very same image, stored.
 *
 * Re-uploading a kit of photos must change nothing and cost nothing: the
 * import compares names, and an uploaded "oil-cooler.webp" is not the stored
 * "/o/i/oil-cooler.webp" by name, only by content. This tells the two apart
 * by content, reading as little as possible:
 *   - only stored photos whose NAME matches an uploaded one are candidates
 *     ("oil-cooler.webp", or "oil-cooler_1.webp" — PhotoStore's and
 *     Magento's name for a second, different photo of that name — under any
 *     extension, since a JPEG uploaded as ".png" is stored as ".jpg");
 *   - a different file size settles it without reading either file;
 *   - only same-size files are hashed, each file at most once per upload.
 * So a catalogue of thousands of distinct photos is never read whole.
 */
class IdenticalPhotos
{
    private const BASE = 'catalog/product';

    public function __construct(
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * @param array<string, string> $photoFiles lower-cased uploaded name => absolute path
     * @param array<string, array<string, string>> $currentImages lower-cased SKU => role code => path, and
     *        PhotoRows::MORE => "a,b" (PhotoMerger::currentImages())
     * @return array<string, string[]> lower-cased uploaded name => stored paths holding the very same image
     */
    public function find(array $photoFiles, array $currentImages): array
    {
        if ($photoFiles === []) {
            return [];
        }

        $byName = [];

        foreach ($currentImages as $images) {
            foreach ($images as $code => $value) {
                foreach (explode(',', (string) $value) as $path) {
                    $path = trim($path);

                    if ($path !== '' && str_starts_with($path, '/')) {
                        $byName[$this->nameKey(basename($path))][$path] = true;
                    }
                }
            }
        }

        $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $hashes = [];
        $identical = [];

        foreach ($photoFiles as $name => $uploadedPath) {
            // "0001_2.jpg" may be a gallery photo stored as "0001_2_1.jpg", whose key is its own name.
            $candidates = array_keys(
                ($byName[$this->nameKey($name)] ?? []) + ($byName[mb_strtolower(pathinfo($name, PATHINFO_FILENAME))] ?? [])
            );

            if ($candidates === [] || !is_file($uploadedPath)) {
                continue;
            }

            $size = filesize($uploadedPath);
            $hash = null;

            foreach ($candidates as $path) {
                $stored = $media->getAbsolutePath(self::BASE . $path);

                if (!is_file($stored) || filesize($stored) !== $size) {
                    continue;
                }

                $hash ??= hash_file('sha256', $uploadedPath);
                $hashes[$stored] ??= hash_file('sha256', $stored);

                if ($hashes[$stored] === $hash) {
                    $identical[$name][] = $path;
                }
            }
        }

        return $identical;
    }

    /**
     * "oil-cooler.webp", "oil-cooler_1.webp" and "oil-cooler.jpg" share a key:
     * a stored copy may carry the suffix the uploader adds to a second file of
     * the same name, and the extension of the image it really is.
     */
    private function nameKey(string $name): string
    {
        return mb_strtolower((string) preg_replace('/_\d+$/', '', pathinfo($name, PATHINFO_FILENAME)));
    }
}
