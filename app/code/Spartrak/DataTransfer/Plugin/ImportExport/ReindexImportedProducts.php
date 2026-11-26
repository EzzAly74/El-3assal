<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Plugin\ImportExport;

use Magento\ImportExport\Model\Import;
use Spartrak\DataTransfer\Model\Import\ImportedProductReindexer;

/**
 * Hooks Model\Import\ImportedProductReindexer onto every product import —
 * System > Data Transfer > Import and this module's Excel import alike.
 *
 * It finishes after invalidateIndex(), the last step both callers run once
 * the data is in, so the core plugins that invalidate indexers have already
 * done so and the validity it restores is not overwritten afterwards.
 */
class ReindexImportedProducts
{
    private const PRODUCT_ENTITY = 'catalog_product';

    public function __construct(
        private readonly ImportedProductReindexer $reindexer
    ) {
    }

    public function beforeImportSource(Import $subject): void
    {
        if ($subject->getEntity() === self::PRODUCT_ENTITY) {
            $this->reindexer->begin();
        }
    }

    public function afterInvalidateIndex(Import $subject, Import $result): Import
    {
        if ($subject->getEntity() === self::PRODUCT_ENTITY) {
            $this->reindexer->finish();
        }

        return $result;
    }
}
