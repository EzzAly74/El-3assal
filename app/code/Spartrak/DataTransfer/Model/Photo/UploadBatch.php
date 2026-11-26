<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Math\Random;
use Magento\MediaStorage\Model\File\UploaderFactory;

/**
 * Where one import's sheet and photos wait until the admin applies them.
 *
 *   var/spartrak_import/<admin user id>/<batch id>/sheet.xlsx
 *                                                 /sheet.name   (the admin's file name)
 *                                                 /photos/0001.jpg ...
 *
 * Under var/, so nothing here is ever reachable from the web, and under the
 * admin's own user id, so one admin can never read or apply another's batch.
 * The batch id is 32 random hex characters and is checked against that
 * pattern before it touches a path. Each photo arrives in its own request
 * (the page uploads them one by one), so no server upload limit caps how
 * many a batch holds. Batches are deleted once applied, and by cron a day
 * after they were last touched (Cron\PurgeUploadBatches).
 */
class UploadBatch
{
    public const ROOT = 'spartrak_import';

    private const PHOTOS = 'photos';

    private const SHEET = 'sheet.xlsx';

    private const SHEET_NAME = 'sheet.name';

    private const ID_PATTERN = '/^[0-9a-f]{32}$/';

    private const HEX = '0123456789abcdef';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly UploaderFactory $uploaderFactory,
        private readonly PhotoFile $photoFile,
        private readonly AuthSession $authSession,
        private readonly Random $random
    ) {
    }

    public function create(): string
    {
        return $this->random->getRandomString(32, self::HEX);
    }

    /**
     * Saves the photo posted as $fileId into the batch, replacing one of the
     * same name (whatever its letter case), and checks it (PhotoFile).
     *
     * @return array{name: string, width: int, height: int, warnings: string[]}
     * @throws LocalizedException when it is not an accepted photo; nothing is kept then
     */
    public function addPhoto(string $batchId, string $fileId): array
    {
        $uploader = $this->uploaderFactory->create(['fileId' => $fileId]);
        $name = basename((string) ($uploader->validateFile()['name'] ?? ''));
        $this->photoFile->assertName($name);

        $var = $this->var();
        $dir = $this->path($batchId, self::PHOTOS);

        foreach ($this->photos($batchId) as $existing) {
            if (strcasecmp($existing, $name) === 0) {
                $var->delete($dir . '/' . $existing);
            }
        }

        $uploader->setAllowedExtensions(array_keys(PhotoRules::TYPES));
        $uploader->setAllowRenameFiles(false);
        $uploader->setFilesDispersion(false);
        $uploader->skipDbProcessing(true);
        $uploader->save($var->getAbsolutePath($dir), $name);

        try {
            return ['name' => $name] + $this->photoFile->check($var->getAbsolutePath($dir . '/' . $name), $name);
        } catch (LocalizedException $e) {
            $var->delete($dir . '/' . $name);

            throw $e;
        }
    }

    /**
     * @throws LocalizedException for a name that is not a plain photo file name
     */
    public function removePhoto(string $batchId, string $name): void
    {
        $this->photoFile->assertName($name);
        $var = $this->var();
        $path = $this->path($batchId, self::PHOTOS) . '/' . $name;

        if ($var->isFile($path)) {
            $var->delete($path);
        }
    }

    /**
     * @throws LocalizedException when it is not an .xlsx file
     */
    public function addSheet(string $batchId, string $fileId): string
    {
        $uploader = $this->uploaderFactory->create(['fileId' => $fileId]);
        $name = basename((string) ($uploader->validateFile()['name'] ?? 'products.xlsx'));
        $uploader->setAllowedExtensions(['xlsx']);
        $uploader->setAllowRenameFiles(false);
        $uploader->setFilesDispersion(false);
        $uploader->skipDbProcessing(true);

        $var = $this->var();
        $var->delete($this->path($batchId, self::SHEET));
        $uploader->save($var->getAbsolutePath($this->path($batchId)), self::SHEET);
        $var->writeFile($this->path($batchId, self::SHEET_NAME), $name);

        return $name;
    }

    /**
     * @return array{path: string, name: string}|null the absolute path of the batch's sheet, and the admin's name for it
     */
    public function sheet(string $batchId): ?array
    {
        $var = $this->var();
        $sheet = $this->path($batchId, self::SHEET);

        if (!$var->isFile($sheet)) {
            return null;
        }

        $nameFile = $this->path($batchId, self::SHEET_NAME);

        return [
            'path' => $var->getAbsolutePath($sheet),
            'name' => $var->isFile($nameFile) ? trim($var->readFile($nameFile)) : self::SHEET,
        ];
    }

    /**
     * @return string[] the batch's photo file names
     */
    public function photos(string $batchId): array
    {
        $var = $this->var();
        $dir = $this->path($batchId, self::PHOTOS);

        if (!$var->isDirectory($dir)) {
            return [];
        }

        $names = [];

        foreach ($var->read($dir) as $path) {
            if ($var->isFile($path)) {
                $names[] = basename($path);
            }
        }

        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * @return array<string, string> lower-cased photo name => its absolute path
     */
    public function photoFiles(string $batchId): array
    {
        $var = $this->var();
        $dir = $this->path($batchId, self::PHOTOS);
        $files = [];

        foreach ($this->photos($batchId) as $name) {
            $files[mb_strtolower($name)] = $var->getAbsolutePath($dir . '/' . $name);
        }

        return $files;
    }

    public function discard(string $batchId): void
    {
        $this->var()->delete($this->path($batchId));
    }

    /**
     * Deletes every batch, of every admin, not touched for $seconds.
     *
     * @return int how many were deleted
     */
    public function purgeOlderThan(int $seconds): int
    {
        $var = $this->var();

        if (!$var->isDirectory(self::ROOT)) {
            return 0;
        }

        $cutoff = time() - $seconds;
        $deleted = 0;

        foreach ($var->read(self::ROOT) as $userDir) {
            if (!$var->isDirectory($userDir)) {
                continue;
            }

            foreach ($var->read($userDir) as $batchDir) {
                if ($var->isDirectory($batchDir) && (int) ($var->stat($batchDir)['mtime'] ?? 0) < $cutoff) {
                    $var->delete($batchDir);
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    /**
     * @throws LocalizedException for a malformed batch id or when no admin is signed in
     */
    private function path(string $batchId, string $file = ''): string
    {
        if (preg_match(self::ID_PATTERN, $batchId) !== 1) {
            throw new LocalizedException(__('This upload has expired. Reload the page and start again.'));
        }

        $userId = (int) $this->authSession->getUser()?->getId();

        if ($userId <= 0) {
            throw new LocalizedException(__('Your admin session has expired. Sign in again.'));
        }

        $path = self::ROOT . '/' . $userId . '/' . $batchId;

        return $file === '' ? $path : $path . '/' . $file;
    }

    private function var(): WriteInterface
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
