<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Spartrak\DataTransfer\Model\Product\Importer;

/**
 * Turns uploaded photos and the sheet's image cells into the image columns
 * Magento's import reads — the rules, and only the rules (no I/O, so every
 * case is unit-tested).
 *
 * MATCHING BY NAME. "0001.jpg" is SKU 0001's main photo; "0001-2.jpg",
 * "0001-3.jpg" (or "0001_2.jpg", "0001_3.jpg") are its gallery, in that
 * order. A SKU is matched without regard to letter case, and the whole name
 * is tried as a SKU first, so a SKU that itself ends in "-2" or "_2" still
 * matches. A photo that matches no product is an error, never silently
 * dropped; so are two photos with the same number.
 *
 * THE CELLS. An exported sheet already holds each product's current images,
 * so "the admin left this alone" means EMPTY or STILL THE CURRENT IMAGE:
 *   - Main image: a SKU-named photo replaces a cell left alone. A cell the
 *     admin changed to another file wins; if a SKU-named photo was uploaded
 *     too, that is a conflict the admin must resolve.
 *   - Small image / Thumbnail / Swatch follow a NEW main image when left
 *     alone and currently the same picture as the main image (or empty) —
 *     a role deliberately given its own picture keeps it.
 *   - More images: the cell is the complete list of extra images when the
 *     admin fills it; gallery photos ("0001-2.jpg") are added to it.
 *   - A product with NO main image (none stored, none given) takes its first
 *     photo as one — the first of More images, else the lowest-numbered
 *     gallery photo — in every role, as Magento's product form does.
 * A cell may name a photo uploaded with the sheet, or one of the product's
 * own stored images — by name ("0001.jpg", as exported) or by stored path
 * ("/0/0/0001.jpg"). A photo uploaded now under the same name wins: that is
 * how a photo is replaced. Anything else is an error.
 *
 * SAME PICTURE, NO CHANGE. A photo uploaded again that is the very image the
 * product already has (PhotoMerger compares the files) counts as that stored
 * image, so re-uploading a whole kit changes nothing and costs nothing.
 *
 * WHAT GOES AWAY. The extra images kept are those in the More images cell
 * (when the admin filled it) or the product's current extras (when not);
 * every stored image that is then neither kept nor used by a role is removed
 * from the product — so replacing a main image replaces it, and deleting a
 * path from More images deletes that image.
 */
class PhotoRows
{
    public const MAIN = 'base_image';

    public const SMALL = 'small_image';

    public const THUMBNAIL = 'thumbnail_image';

    public const SWATCH = 'swatch_image';

    public const MORE = 'additional_images';

    public const ALT = 'base_image_label';

    /** The roles that follow the main image. */
    public const FOLLOWERS = [self::SMALL, self::THUMBNAIL, self::SWATCH];

    public const ROLES = [self::MAIN, self::SMALL, self::THUMBNAIL, self::SWATCH];

    /** A gallery photo's name without its extension: the SKU, "-" or "_", the number. */
    public const GALLERY_STEM = '/^(.+)[-_](\d+)$/';

    /**
     * @param string[] $photoNames uploaded photo file names
     * @param array<string, string> $knownSkus lower-cased SKU => SKU, of the sheet's rows and the catalogue
     * @param array<string, true> $namedInSheet lower-cased names a sheet image cell gives — those photos
     *        have their product from the sheet, whatever they are called
     * @return array{bySku: array<string, array{main: string[], gallery: array<int, string[]>}>, unmatched: string[]}
     *         bySku is keyed by the SKU as $knownSkus spells it; gallery is number => the photos given it
     *         (more than one is an error applyToRow reports), ordered by number
     */
    public function match(array $photoNames, array $knownSkus, array $namedInSheet = []): array
    {
        $bySku = [];
        $unmatched = [];

        foreach ($photoNames as $name) {
            if (isset($namedInSheet[mb_strtolower($name)])) {
                continue;
            }

            $stem = pathinfo($name, PATHINFO_FILENAME);
            $sku = $knownSkus[mb_strtolower($stem)] ?? null;

            if ($sku !== null) {
                $bySku[$sku]['main'][] = $name;
                $bySku[$sku]['gallery'] ??= [];

                continue;
            }

            if (preg_match(self::GALLERY_STEM, $stem, $m) === 1 && isset($knownSkus[mb_strtolower($m[1])])) {
                $sku = $knownSkus[mb_strtolower($m[1])];
                $bySku[$sku]['main'] ??= [];
                $bySku[$sku]['gallery'][(int) $m[2]][] = $name;

                continue;
            }

            $unmatched[] = $name;
        }

        foreach ($bySku as &$photos) {
            ksort($photos['gallery']);
        }

        return ['bySku' => $bySku, 'unmatched' => $unmatched];
    }

    /**
     * Applies the cell rules to one default-scope row.
     *
     * @param array<string, string> $values the row, import code => value; the image cells are read and rewritten
     * @param array{main: string[], gallery: array<int, string[]>} $photos this SKU's matched photos (match())
     * @param array<string, string> $uploaded lower-cased name => name, every photo of the upload
     * @param array<string, string> $current the product's stored images: role code => path, and self::MORE => "a,b"
     * @param array<string, string[]> $identical lower-cased uploaded name => stored paths holding the very same
     *        image (PhotoMerger compares the files). Uploading a photo a product already has changes nothing.
     * @return array{values: array<string, string>, errors: string[], remove: string[]}
     *         errors are messages without the row prefix; remove are stored paths to take off the product
     */
    public function applyToRow(array $values, array $photos, array $uploaded, array $current, array $identical = []): array
    {
        $errors = [];
        $stored = $this->storedImages($current);
        $own = fn (string $name): string => $this->ownCopy($name, $identical, $stored);

        foreach ([...self::ROLES, self::MORE] as $code) {
            $cell = $values[$code] ?? '';

            if ($cell === '' || $cell === Importer::EMPTY_VALUE) {
                continue;
            }

            $resolved = [];

            foreach ($this->list($cell) as $token) {
                $file = $this->resolve($token, $uploaded, $stored);
                $file = $file !== null && !str_starts_with($file, '/') ? $own($file) : $file;

                if ($file === null) {
                    $errors[] = str_starts_with($token, '/')
                        ? (string) __('"%1" is not one of this product\'s images.', $token)
                        : (string) __('The photo "%1" was not uploaded with the sheet.', $token);

                    continue;
                }

                $resolved[] = $file;
            }

            $values[$code] = implode(',', $resolved);
        }

        $leftAlone = fn (string $code): bool => ($values[$code] ?? '') === '' || ($values[$code] ?? '') === ($current[$code] ?? '');

        if (count($photos['main']) > 1) {
            $errors[] = (string) __('More than one main photo was uploaded: %1. Keep one.', implode(', ', $photos['main']));
        } elseif ($photos['main'] !== []) {
            $mainPhoto = $own($photos['main'][0]);

            if ($leftAlone(self::MAIN)) {
                $values[self::MAIN] = $mainPhoto;
            } elseif ($values[self::MAIN] !== $mainPhoto) {
                $errors[] = (string) __(
                    'The sheet sets the main image to "%1", and "%2" was uploaded for this product too. Keep one.',
                    $values[self::MAIN],
                    $photos['main'][0]
                );
            }
        }

        // A product with no main image takes its first photo as one, as
        // Magento's product form does — never left with photos but no image
        // for the category page, the cart and search.
        if ($photos['main'] === [] && ($values[self::MAIN] ?? '') === '' && ($current[self::MAIN] ?? '') === '') {
            $typed = $values[self::MORE] ?? '';
            $extras = $this->list($typed === Importer::EMPTY_VALUE ? '' : $typed);
            $gallery = array_values($photos['gallery']);
            $values[self::MAIN] = $extras[0] ?? ($gallery === [] ? '' : $own($gallery[0][0]));
        }

        $newMain = ($values[self::MAIN] ?? '') !== '' && ($values[self::MAIN] ?? '') !== ($current[self::MAIN] ?? '');

        if ($newMain) {
            foreach (self::FOLLOWERS as $code) {
                $followsMain = ($current[$code] ?? '') === '' || ($current[$code] ?? '') === ($current[self::MAIN] ?? '');

                if ($leftAlone($code) && $followsMain) {
                    $values[$code] = $values[self::MAIN];
                }
            }
        }

        foreach ($photos['gallery'] as $number => $names) {
            if (count($names) > 1) {
                $errors[] = (string) __(
                    'More than one photo number %1 was uploaded: %2. Keep one.',
                    $number,
                    implode(', ', $names)
                );
            }
        }

        $moreTyped = $values[self::MORE] ?? '';

        if ($photos['gallery'] !== []) {
            $values[self::MORE] = implode(',', array_unique([
                ...$this->list($moreTyped === Importer::EMPTY_VALUE ? '' : $moreTyped),
                ...array_map(static fn (array $names): string => $own($names[0]), array_values($photos['gallery'])),
            ]));
        }

        // The extras are the gallery minus the role images, as ProductValues
        // reads them; a photo that became the main image is not also an extra.
        if (($values[self::MORE] ?? '') !== '' && $values[self::MORE] !== Importer::EMPTY_VALUE) {
            $values[self::MORE] = implode(',', array_diff($this->list($values[self::MORE]), $this->roleImages($values, $current)));
        }

        $remove = $this->removed($values, $moreTyped, $current, $stored);

        // Clearing the extras is done by removal; Magento's import would read
        // the marker as a file name.
        if (($values[self::MORE] ?? '') === Importer::EMPTY_VALUE) {
            $values[self::MORE] = '';
        }

        return ['values' => $values, 'errors' => $errors, 'remove' => $remove];
    }

    /**
     * @param array<string, string> $values the resolved row
     * @param array<string, string> $current
     * @param string[] $stored
     * @return string[]
     */
    private function removed(array $values, string $moreTyped, array $current, array $stored): array
    {
        if ($stored === []) {
            return [];
        }

        $roles = $this->roleImages($values, $current);

        $extras = match (true) {
            $moreTyped === Importer::EMPTY_VALUE => [],
            $moreTyped !== '' => $this->list($moreTyped),
            default => array_diff($this->list($current[self::MORE] ?? ''), array_map(
                static fn (string $code): string => $current[$code] ?? '',
                self::ROLES
            )),
        };

        return array_values(array_diff($stored, $roles, $extras));
    }

    /**
     * The image each role will have: an empty role cell keeps the role's current image.
     *
     * @param array<string, string> $values
     * @param array<string, string> $current
     * @return string[]
     */
    private function roleImages(array $values, array $current): array
    {
        return array_map(
            static fn (string $code): string => ($values[$code] ?? '') !== '' ? $values[$code] : ($current[$code] ?? ''),
            self::ROLES
        );
    }

    /**
     * The product's stored copy of an uploaded photo when it already has the
     * very same image, else the uploaded name (a new photo).
     *
     * @param array<string, string[]> $identical
     * @param string[] $stored
     */
    private function ownCopy(string $uploadedName, array $identical, array $stored): string
    {
        foreach ($identical[mb_strtolower($uploadedName)] ?? [] as $path) {
            if (in_array($path, $stored, true)) {
                return $path;
            }
        }

        return $uploadedName;
    }

    /**
     * @param array<string, string> $uploaded
     * @param string[] $stored
     */
    private function resolve(string $token, array $uploaded, array $stored): ?string
    {
        if (str_starts_with($token, '/')) {
            return in_array($token, $stored, true) ? $token : null;
        }

        // A photo uploaded now wins: same name, new picture.
        if (isset($uploaded[mb_strtolower($token)])) {
            return $uploaded[mb_strtolower($token)];
        }

        // Otherwise a bare name is one of the product's own photos, as the
        // export writes them ("oil-cooler.webp" for "/o/i/oil-cooler.webp").
        foreach ($stored as $path) {
            if (strcasecmp(basename($path), $token) === 0) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $current
     * @return string[] every stored image path of the product
     */
    private function storedImages(array $current): array
    {
        $paths = $this->list($current[self::MORE] ?? '');

        foreach (self::ROLES as $code) {
            $paths[] = $current[$code] ?? '';
        }

        return array_values(array_unique(array_filter($paths)));
    }

    /**
     * @return string[]
     */
    private function list(string $cell): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $cell)), static fn (string $v): bool => $v !== ''));
    }
}
