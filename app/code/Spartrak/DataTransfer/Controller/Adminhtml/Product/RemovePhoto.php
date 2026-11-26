<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

/**
 * Takes one photo back out of the admin's upload batch — the "remove" next to
 * a photo the preview could not match.
 */
class RemovePhoto extends AbstractBatchAction
{
    protected function handle(string $batchId): array
    {
        $this->batch->removePhoto($batchId, (string) $this->getRequest()->getParam('name'));

        return [];
    }
}
