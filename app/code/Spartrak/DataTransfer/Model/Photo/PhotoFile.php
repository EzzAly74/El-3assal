<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Image\Adapter\AbstractAdapter;
use Magento\Framework\Image\AdapterFactory;
use Psr\Log\LoggerInterface;

/**
 * Proves one uploaded file is the photo it claims to be, and keeps it no
 * larger than the store keeps any product photo (PhotoRules).
 *
 * In order, and the first failure rejects the file:
 *   1. the name is a plain file name with an accepted extension;
 *   2. the bytes are a JPEG, PNG or WebP image — a script, or any other file,
 *      renamed .jpg is refused. A real photo under the wrong one of those
 *      extensions (a JPEG saved as .png, as phones and chat apps do) is
 *      accepted, and stored under its true one (PhotoRules::storedName());
 *   3. the image decodes (Magento's own image adapter, the one that will
 *      later make every storefront size of it).
 * Then a photo larger than the store's upload limit is scaled down, keeping
 * its proportions, so the storefront never serves more pixels than the store
 * allows. A photo smaller than the storefront shows is kept and flagged.
 */
class PhotoFile
{
    /**
     * A decoded image takes 4 bytes a pixel (GD truecolor), and resizing holds
     * the source and the result at once — this many bytes a pixel in all.
     */
    private const BYTES_PER_PIXEL_WHILE_RESIZING = 8;

    public function __construct(
        private readonly PhotoRules $rules,
        private readonly AdapterFactory $adapterFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param string $absolutePath the file, already under its final staged name
     * @return array{width: int, height: int, warnings: string[]}
     * @throws LocalizedException when the file is not an accepted photo
     */
    public function check(string $absolutePath, string $fileName): array
    {
        $this->assertName($fileName);
        $info = $this->imageSize($absolutePath);
        $type = $info === false ? IMAGETYPE_UNKNOWN : (int) $info[2];

        if (!in_array($type, PhotoRules::TYPES, true)) {
            throw new LocalizedException(__(
                '"%1" is not a JPG, PNG or WebP image. Save it again from an image editor as one of those.',
                $fileName
            ));
        }

        if (!$this->fitsInMemory((int) $info[0], (int) $info[1])) {
            throw new LocalizedException(__(
                '"%1" is %2×%3 pixels — too large to process. Save it at a smaller size and upload it again.',
                $fileName,
                (int) $info[0],
                (int) $info[1]
            ));
        }

        try {
            $adapter = $this->adapterFactory->create();

            if (!$adapter instanceof AbstractAdapter) {
                throw new \LogicException('The configured image adapter cannot resize.');
            }

            $adapter->open($absolutePath);
        } catch (\Exception $e) {
            // The adapter's message names server paths; it goes to the log only.
            $this->logger->warning('Excel import: an uploaded photo could not be decoded.', ['exception' => $e]);

            throw new LocalizedException(__('"%1" could not be read as an image. Open it in an image editor, save it again and re-upload it.', $fileName), $e);
        }

        $width = (int) $adapter->getOriginalWidth();
        $height = (int) $adapter->getOriginalHeight();
        $warnings = [];
        $storedName = $this->rules->storedName($fileName, $type);

        if ($storedName !== $fileName) {
            $warnings[] = (string) __(
                'It is a %1 image, not %2: it will be stored as %3.',
                strtoupper($this->rules->extension($storedName)),
                strtoupper($this->rules->extension($fileName)),
                $storedName
            );
        }

        $limit = $this->rules->largestKept();

        if ($limit !== null && ($width > $limit[0] || $height > $limit[1])) {
            $adapter->keepAspectRatio(true);
            $adapter->constrainOnly(true);
            $adapter->keepFrame(false);
            $adapter->resize($limit[0], $limit[1]);
            $adapter->save($absolutePath);

            [$width, $height] = $this->imageSize($absolutePath) ?: [$width, $height];
            $warnings[] = (string) __('Scaled down to %1×%2, the largest size the store keeps.', $width, $height);
        }

        $sharp = $this->rules->smallestSharp();

        if ($sharp > 0 && max($width, $height) < $sharp) {
            $warnings[] = (string) __(
                'Only %1×%2: the product page shows photos at %3×%3, so this one will look blurry.',
                $width,
                $height,
                $sharp
            );
        }

        return ['width' => (int) $width, 'height' => (int) $height, 'warnings' => $warnings];
    }

    /**
     * @throws LocalizedException when the name is not a plain photo file name
     */
    public function assertName(string $fileName): void
    {
        if (!$this->rules->isAcceptedName($fileName)) {
            throw new LocalizedException(__(
                '"%1": use a plain name of Latin letters, digits, "-" or "_", ending in .jpg, .png or .webp — for example 0001.jpg or 0001-2.jpg.',
                $fileName
            ));
        }
    }

    /**
     * A file's header states its size before a single pixel is decoded, so a
     * "decompression bomb" — a few kilobytes claiming 50 000 × 50 000 pixels —
     * is refused here instead of exhausting PHP's memory mid-request.
     */
    private function fitsInMemory(int $width, int $height): bool
    {
        $limit = $this->bytes((string) ini_get('memory_limit'));

        if ($limit <= 0) {
            return true;
        }

        return $width * $height * self::BYTES_PER_PIXEL_WHILE_RESIZING < $limit - memory_get_usage(true);
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * getimagesize() on a file that is not an image raises a warning, which
     * Magento's error handler turns into an exception; either way the answer
     * is "not an image" (as in core's AbstractAdapter::validateUploadFile()).
     *
     * @return array<int|string, mixed>|false
     */
    private function imageSize(string $absolutePath): array|false
    {
        try {
            return getimagesize($absolutePath);
        } catch (\Throwable) {
            return false;
        }
    }
}
