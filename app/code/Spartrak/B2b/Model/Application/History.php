<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Spartrak\B2b\Model\ResourceModel\ApplicationEvent;

/**
 * What has happened to a customer's application, in order.
 *
 * The customer attributes hold the current state (status, submitted_at). This
 * holds the path, which Figma needs twice on the "pending again" page
 * (1604:87650): the band says "بعت التعديلات يوم …" — the date of the latest
 * resubmission, not the first submission — and the history line lists every
 * step: "اتبعت ٢٤ نوفمبر · محتاج تعديل ٢٥ نوفمبر · اتعدّل واتبعت ٢٦ نوفمبر".
 *
 * Written by Draft (submitted, resubmitted) and Reviewer (changes requested,
 * approved); deleted by Cancellation with the rest of the application.
 */
class History
{
    public const SUBMITTED = 'submitted';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const RESUBMITTED = 'resubmitted';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public function __construct(
        private readonly ApplicationEvent $events,
        private readonly DateTime $dateTime
    ) {
    }

    public function record(int $customerId, string $event): void
    {
        $this->events->insert($customerId, $event, $this->dateTime->gmtDate());
    }

    /**
     * @return array<int, array{event: string, created_at: string}> oldest first, dates in UTC
     */
    public function forCustomer(int $customerId): array
    {
        return $this->events->forCustomer($customerId);
    }

    /**
     * The latest submission event (first submission or resubmission), or null
     * when the customer never submitted. Its `event` says which variant of the
     * pending page to draw.
     *
     * @param array<int, array{event: string, created_at: string}> $events
     * @return array{event: string, created_at: string}|null
     */
    public function latestSubmission(array $events): ?array
    {
        $latest = null;

        foreach ($events as $event) {
            if ($event['event'] === self::SUBMITTED || $event['event'] === self::RESUBMITTED) {
                $latest = $event;
            }
        }

        return $latest;
    }

    public function clear(int $customerId): void
    {
        $this->events->deleteForCustomer($customerId);
    }
}
