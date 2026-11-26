<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\Photo\UploadBatch;
use Spartrak\DataTransfer\Model\Product\Importer;

/**
 * Every check an import would run, Magento's validation included, with
 * nothing written: what the admin reviews before pressing Apply.
 */
class Preview extends AbstractBatchAction
{
    public function __construct(
        Context $context,
        UploadBatch $batch,
        JsonFactory $jsonFactory,
        LoggerInterface $logger,
        private readonly Importer $importer
    ) {
        parent::__construct($context, $batch, $jsonFactory, $logger);
    }

    protected function handle(string $batchId): array
    {
        return ['preview' => $this->importer->preview($batchId)];
    }
}
