<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Test\Unit\Plugin\Sales;

use Magento\Sales\Block\Adminhtml\Order\View\History;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Spartrak\PickupLocation\Model\ChannelStatusPolicy;
use Spartrak\PickupLocation\Model\ConsignmentPolicy;
use Spartrak\PickupLocation\Model\DeliveryStatus;
use Spartrak\PickupLocation\Model\FulfilmentChannel;
use Spartrak\PickupLocation\Plugin\Sales\FilterStatusesByChannel;

/**
 * @covers \Spartrak\PickupLocation\Plugin\Sales\FilterStatusesByChannel
 * @covers \Spartrak\PickupLocation\Model\ChannelStatusPolicy
 * @covers \Spartrak\PickupLocation\Model\DeliveryStatus
 */
class FilterStatusesByChannelTest extends TestCase
{
    private FilterStatusesByChannel $plugin;

    protected function setUp(): void
    {
        // Courier delivery: FulfilmentChannel answers neither pickup type.
        $channel = $this->createMock(FulfilmentChannel::class);
        $channel->method('get')->willReturn('');

        $this->plugin = new FilterStatusesByChannel(
            new ChannelStatusPolicy($channel, $this->createMock(ConsignmentPolicy::class))
        );
    }

    /**
     * @param array<string, string> $statuses
     * @return string[]
     */
    private function offered(string $state, string $status, array $statuses): array
    {
        $order = $this->createMock(Order::class);
        $order->method('getState')->willReturn($state);
        $order->method('getStatus')->willReturn($status);

        $history = $this->createMock(History::class);
        $history->method('getOrder')->willReturn($order);

        return array_keys($this->plugin->afterGetStatuses($history, $statuses));
    }

    public function testNewOrderOffersTheWorkflowInOrderWithoutCorePending(): void
    {
        // Core's order: alphabetical-ish and with `pending` in it.
        $statuses = [
            'canceled' => 'Canceled',
            DeliveryStatus::DELIVERED => 'Delivered',
            'pending' => 'Pending',
            DeliveryStatus::AWAITING_APPROVAL => 'Pending Approval',
            'processing' => 'Processing',
            DeliveryStatus::PACKED => 'Ready for Shipment',
            DeliveryStatus::READY_FOR_PICKUP => 'Ready for collection at the branch',
            DeliveryStatus::OUT_FOR_DELIVERY => 'Shipped',
            'holded' => 'On Hold',
        ];

        self::assertSame(
            [
                DeliveryStatus::AWAITING_APPROVAL,
                'processing',
                DeliveryStatus::PACKED,
                DeliveryStatus::OUT_FOR_DELIVERY,
                DeliveryStatus::DELIVERED,
                'canceled',
                'holded',
            ],
            $this->offered(Order::STATE_NEW, DeliveryStatus::AWAITING_APPROVAL, $statuses)
        );
    }

    public function testAnOrderAlreadyPendingKeepsPendingSoTheCurrentStatusIsShown(): void
    {
        self::assertSame(
            [DeliveryStatus::AWAITING_APPROVAL, 'pending'],
            $this->offered(Order::STATE_NEW, 'pending', [
                'pending' => 'Pending',
                DeliveryStatus::AWAITING_APPROVAL => 'Pending Approval',
            ])
        );
    }

    public function testPendingApprovalIsNotOfferedOnceTheOrderIsProcessing(): void
    {
        // Older installs still assign it to `processing` in the database.
        self::assertSame(
            ['processing', DeliveryStatus::PACKED],
            $this->offered(Order::STATE_PROCESSING, 'processing', [
                DeliveryStatus::AWAITING_APPROVAL => 'Pending Approval',
                DeliveryStatus::PACKED => 'Ready for Shipment',
                'processing' => 'Processing',
            ])
        );
    }

    public function testApprovalIsNotUndoneBetweenStates(): void
    {
        self::assertTrue(DeliveryStatus::isAllowedInState(DeliveryStatus::AWAITING_APPROVAL, Order::STATE_NEW));
        self::assertFalse(DeliveryStatus::isAllowedInState(DeliveryStatus::AWAITING_APPROVAL, Order::STATE_PROCESSING));
        self::assertTrue(DeliveryStatus::isAllowedInState(DeliveryStatus::PACKED, Order::STATE_NEW));
    }
}
