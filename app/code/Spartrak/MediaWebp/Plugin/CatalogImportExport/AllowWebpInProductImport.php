<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\MediaWebp\Plugin\CatalogImportExport;

use Magento\CatalogImportExport\Model\Import\Uploader;

/**
 * Lets Magento's product import store WebP product images.
 *
 * The import's Uploader sets its allowed extensions in init() from its own
 * jpg/jpeg/gif/png map, so a .webp in an import's image column is refused
 * with "Disallowed file type" before any image code runs.
 * setAllowedExtensions() APPENDS, so this adds webp after core's list and
 * replaces nothing. Decoding is covered by this module's Gd2 adapter, which
 * the same init() registers as the upload's validation callback.
 */
class AllowWebpInProductImport
{
    public function afterInit(Uploader $subject, mixed $result = null): mixed
    {
        $subject->setAllowedExtensions(['webp']);

        return $result;
    }
}
