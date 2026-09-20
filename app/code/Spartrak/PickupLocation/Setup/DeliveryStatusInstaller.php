<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Setup;

use Magento\Sales\Model\Order\Status;
use Magento\Sales\Model\Order\StatusFactory;
use Magento\Sales\Model\ResourceModel\Order\Status as StatusResource;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;
use Spartrak\PickupLocation\Model\DeliveryStatus;

/**
 * Creates fulfilment statuses and assigns them to their states.
 *
 * ===========================================================================
 * WHY THIS IS A SERVICE AND NOT THE BODY OF A PATCH
 * ===========================================================================
 * A data patch runs ONCE per install and is never re-run, which is correct and
 * is also why a single patch cannot own this job for ever: every status added
 * after the first release needs a patch of its own, and each of those would
 * otherwise carry its own copy of "create it if absent, assign every state,
 * never overwrite a label the merchant has edited".
 *
 * Three rules, three chances to write one of them differently. So the rules
 * live here, once, and each patch says only WHICH statuses it is responsible
 * for — Setup\Patch\Data\AddDeliveryStatuses for the original four,
 * AddReadyForPickupStatus for the branch station added after it.
 *
 * ===========================================================================
 * IDEMPOTENT, AND NON-DESTRUCTIVE ABOUT LABELS
 * ===========================================================================
 * A status is created only when absent, and an existing one is left exactly as
 * it is — a merchant may have edited the label, and a setup script must not
 * undo that. Only the state ASSIGNMENT is re-asserted, because without it the
 * status does not appear in the order view's dropdown at all and the station is
 * unreachable.
 */
class DeliveryStatusInstaller
{
    public function __construct(
        private readonly StatusFactory $statusFactory,
        private readonly StatusResource $statusResource,
        private readonly StatusCollectionFactory $statusCollectionFactory
    ) {
    }

    /**
     * @param string[] $codes Keys of Model\DeliveryStatus::all(); every one
     *                        when omitted.
     */
    public function install(array $codes = []): void
    {
        $definitions = DeliveryStatus::all();

        if ($codes !== []) {
            $definitions = array_intersect_key($definitions, array_flip($codes));
        }

        if ($definitions === []) {
            return;
        }

        $existing = [];

        foreach ($this->statusCollectionFactory->create() as $status) {
            $existing[(string) $status->getStatus()] = $status;
        }

        foreach ($definitions as $code => $definition) {
            /** @var Status|null $status */
            $status = $existing[$code] ?? null;

            if ($status === null) {
                $status = $this->statusFactory->create();
                $status->setData([
                    'status' => $code,
                    'label' => $definition['label'],
                ]);
                $this->statusResource->save($status);
            }

            /*
             * EVERY state the station may stand in, not one, and `false` for
             * isDefault — see Model\DeliveryStatus for why none of these may
             * become a state's default, and for why a station assigned to a
             * single state becomes unreachable the moment the order is in
             * another one.
             */
            foreach ($definition['states'] as $state) {
                $status->assignState($state, false, true);
            }
        }
    }
}
