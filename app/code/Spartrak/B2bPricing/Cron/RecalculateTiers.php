<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Cron;

use Psr\Log\LoggerInterface;
use Spartrak\B2bPricing\Model\Tier\Recalculator;

/**
 * The nightly re-sort of business customers into their automatic tiers.
 *
 * It logs every run, including the ones that changed nothing. A tier
 * programme that silently stops working is only discovered by the customer
 * whose discount went missing, and "did the cron run?" has to be answerable
 * from the log rather than from the data.
 *
 * A failure is caught and logged rather than left to bubble: Magento marks
 * the job as errored and retries on the next schedule either way, and a
 * stack trace in the log with the job name beside it is what makes the cause
 * findable.
 */
class RecalculateTiers
{
    public function __construct(
        private readonly Recalculator $recalculator,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        try {
            $summary = $this->recalculator->run();
        } catch (\Throwable $e) {
            $this->logger->error('Spartrak_B2bPricing: the tier recalculation failed.', ['exception' => $e]);

            return;
        }

        $message = 'Spartrak_B2bPricing: tier recalculation — ' . $summary->describe();

        if ($summary->wasSkipped()) {
            // Not an error, but not normal either: an admin has left the
            // feature half-configured and nobody is being re-tiered.
            $this->logger->notice($message);

            return;
        }

        $this->logger->info($message);
    }
}
