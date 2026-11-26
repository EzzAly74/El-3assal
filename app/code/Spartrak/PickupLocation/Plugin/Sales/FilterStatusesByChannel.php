<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Plugin\Sales;

use Magento\Sales\Block\Adminhtml\Order\View\History;
use Spartrak\PickupLocation\Model\ChannelStatusPolicy;
use Spartrak\PickupLocation\Model\DeliveryStatus;

/**
 * The admin order page's status dropdown offers only this order's own
 * fulfilment statuses — see Model\ChannelStatusPolicy.
 *
 * The dropdown IS the rule (business decision: show only the statuses that fit
 * the order's shipping method, rather than offering all and refusing some).
 *
 * The order's CURRENT status is always kept in the list, even if it belongs to
 * another channel (an order moved before this rule existed): core preselects
 * the current status, and a dropdown that cannot show it would silently post a
 * different one with the next comment.
 *
 * ===========================================================================
 * IN WORKFLOW ORDER, AND WITHOUT CORE `pending` (2026-10-19)
 * ===========================================================================
 * The business specifies the workflow as a sequence — Pending Approval,
 * Processing, Ready for Shipment, Shipped, Delivered — so the dropdown lists
 * it in that order, followed by everything outside it (cancel, hold…) in
 * core's own order. Core sorts by nothing the admin can read.
 *
 * Core `pending` is superseded by Pending Approval as the status of a new
 * order (Model\DeliveryStatus). It stays assigned to `new` so orders already
 * carrying it are untouched, and it stays in the list for exactly those
 * orders (the current-status rule above) — it is just no longer offered as
 * somewhere to move an order TO.
 */
class FilterStatusesByChannel
{
    private const SUPERSEDED = ['pending'];

    public function __construct(
        private readonly ChannelStatusPolicy $policy
    ) {
    }

    /**
     * @param array<string, mixed> $result status code => label
     * @return array<string, mixed>
     */
    public function afterGetStatuses(History $subject, $result): array
    {
        $order = $subject->getOrder();
        $current = (string) $order->getStatus();

        $statuses = array_filter(
            (array) $result,
            fn ($label, $code): bool => $code === $current || (
                !in_array((string) $code, self::SUPERSEDED, true)
                && $this->policy->isAllowed($order, (string) $code)
            ),
            ARRAY_FILTER_USE_BOTH
        );

        return $this->sortByWorkflow($statuses);
    }

    /**
     * Stable: statuses outside the workflow keep core's relative order.
     *
     * @param array<string, mixed> $statuses
     * @return array<string, mixed>
     */
    private function sortByWorkflow(array $statuses): array
    {
        $rank = [];
        $index = 0;

        foreach (array_keys($statuses) as $code) {
            $position = DeliveryStatus::workflowPosition((string) $code);
            // Outside the workflow sorts after every step, in arrival order.
            $rank[$code] = [$position ?? PHP_INT_MAX, $index++];
        }

        uksort($statuses, static fn ($a, $b): int => $rank[$a] <=> $rank[$b]);

        return $statuses;
    }
}
