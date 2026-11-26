<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Cron;

use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\Photo\UploadBatch;

/**
 * Deletes import upload batches (a sheet and its photos waiting under var/)
 * that nobody has touched for a day: started and never applied, or applied
 * with errors and abandoned. An applied batch is deleted at once; this is
 * only the safety net that keeps var/ from filling with forgotten photos.
 */
class PurgeUploadBatches
{
    private const MAX_AGE_SECONDS = 86400;

    public function __construct(
        private readonly UploadBatch $batch,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $deleted = $this->batch->purgeOlderThan(self::MAX_AGE_SECONDS);

        if ($deleted > 0) {
            $this->logger->info(sprintf('Excel import: deleted %d abandoned upload batches.', $deleted));
        }
    }
}
