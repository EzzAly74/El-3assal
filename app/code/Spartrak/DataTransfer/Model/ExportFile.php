<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Filesystem;

/**
 * Where the generated sheets live, and how they reach the admin's browser.
 *
 * var/spartrak_datatransfer/ — under var/, never pub/: a product or order
 * export is private data, so it is only ever streamed by an ACL-checked admin
 * controller, and deleted as soon as it has been sent (`rm`).
 */
class ExportFile
{
    private const DIRECTORY = 'spartrak_datatransfer';

    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly FileFactory $fileFactory
    ) {
    }

    public function absolutePath(string $fileName): string
    {
        $var = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $var->create(self::DIRECTORY);

        return $var->getAbsolutePath(self::DIRECTORY . '/' . basename($fileName));
    }

    /**
     * Streams the file as a download and removes it afterwards.
     */
    public function download(string $fileName): ResponseInterface
    {
        $fileName = basename($fileName);

        return $this->fileFactory->create(
            $fileName,
            ['type' => 'filename', 'value' => self::DIRECTORY . '/' . $fileName, 'rm' => true],
            DirectoryList::VAR_DIR,
            self::XLSX_MIME
        );
    }
}
