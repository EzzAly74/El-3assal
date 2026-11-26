<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Observer;

use Magento\CatalogImportExport\Model\Import\Product as ProductImport;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\DataTransfer\Model\Import\ImportedProductReindexer;

/**
 * catalog_product_import_bunch_save_after: note the ids of the products this
 * bunch saved, for Model\Import\ImportedProductReindexer to reindex when the
 * import is done.
 */
class CollectImportedProducts implements ObserverInterface
{
    public function __construct(
        private readonly ImportedProductReindexer $reindexer
    ) {
    }

    public function execute(Observer $observer): void
    {
        $adapter = $observer->getEvent()->getData('adapter');

        if (!$adapter instanceof ProductImport) {
            return;
        }

        $ids = [];

        foreach ((array) $observer->getEvent()->getData('bunch') as $row) {
            $sku = (string) ($row[ProductImport::COL_SKU] ?? '');
            $entityId = $sku !== '' ? ($adapter->getNewSku($sku)['entity_id'] ?? null) : null;

            if ($entityId !== null) {
                $ids[] = (int) $entityId;
            }
        }

        $this->reindexer->add($ids);
    }
}
