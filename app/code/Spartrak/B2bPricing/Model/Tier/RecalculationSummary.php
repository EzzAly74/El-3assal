<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\Phrase;

/**
 * What one recalculation run did.
 *
 * A run that reports nothing is a run nobody can tell apart from a run that
 * did not happen — which matters most for the cron, where there is no admin
 * watching. Every number here ends up in the log line and in the message an
 * admin sees after pressing Recalculate.
 */
class RecalculationSummary
{
    public function __construct(
        public readonly int $measured = 0,
        public readonly int $promoted = 0,
        public readonly int $removed = 0,
        public readonly int $keptManual = 0,
        public readonly int $groupsChanged = 0,
        public readonly ?Phrase $skippedBecause = null
    ) {
    }

    public static function skipped(Phrase $reason): self
    {
        return new self(skippedBecause: $reason);
    }

    public function wasSkipped(): bool
    {
        return $this->skippedBecause !== null;
    }

    public function changed(): int
    {
        return $this->promoted + $this->removed;
    }

    public function describe(): Phrase
    {
        if ($this->wasSkipped()) {
            return $this->skippedBecause;
        }

        return __(
            'Measured %1 business customers: %2 moved into a tier, %3 taken out, '
            . '%4 left alone because an admin had assigned them by hand. '
            . '%5 customer groups updated.',
            $this->measured,
            $this->promoted,
            $this->removed,
            $this->keptManual,
            $this->groupsChanged
        );
    }
}
