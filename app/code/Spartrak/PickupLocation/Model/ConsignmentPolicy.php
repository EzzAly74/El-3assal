<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * DOES THIS ORDER TRAVEL WITH A NAMED DRIVER?
 *
 * One question, asked by four screens, answered in one place: the admin order
 * view's "Station consignment" panel, the gate that refuses dispatch without
 * one, the driver card on the customer's order page, and the wording of the
 * tracking rail's third station.
 *
 * ===========================================================================
 * `استلام من الموقف` IS ONE CARRIER OVER SEVERAL NETWORKS
 * ===========================================================================
 * REPORTED DEFECT: every depot order got the driver-and-vehicle flow. The admin
 * order view opened a "Station consignment" section on all of them — with a
 * yellow "Waiting for payment approval. Invoice this order first" band, five
 * required fields and a photo upload — and the dispatch gate refused to move
 * any of them out for delivery until all five were filled.
 *
 * That is true of ONE transport network, the one BUSINESS.md section 12 was
 * written about: the parcel is handed to a driver, the customer is given his
 * name and number and the vehicle's plate, and the two meet at the station.
 *
 * It is not true of the others. On those the parcel simply waits at the station
 * to be collected — exactly as it waits at a branch. There is no driver to
 * name, nobody for the customer to ring, and no vehicle to photograph, so
 * demanding five fields before dispatch blocks a shipment on information that
 * does not exist, and showing the customer a driver card would promise them a
 * person who is not coming.
 *
 * ===========================================================================
 * THE RULE IS A FACT ABOUT THE OPERATOR, AND IT IS ADMIN-MANAGED
 * ===========================================================================
 * `spartrak_pickup_operator.requires_consignment`, edited on the operator's own
 * form. NOTHING IN THIS CODEBASE NAMES AN OPERATOR — not a code, not an id, not
 * a configuration field pointing at one. A merchant who signs a second network
 * that delivers with drivers ticks a checkbox; one who stops using the first
 * unticks it. See etc/db_schema.xml for why the flag is a column on the
 * operator rather than a setting naming one.
 *
 * ===========================================================================
 * FALSE IS THE SAFE ANSWER, AND IT IS THE DEFAULT
 * ===========================================================================
 * Every uncertain case answers false: a delivery or a branch order, a depot
 * whose destination nobody recorded, a depot whose operator was deleted or
 * disabled, an operator nobody has ticked. False means "behave like a branch
 * collection" — ask for nothing, block nothing, promise nothing — which is the
 * outcome that cannot strand a parcel or mislead a customer.
 *
 * The one place that deliberately does NOT use this answer alone is the admin
 * panel, which also opens for a depot order whose destination is unknown,
 * because that panel is the screen where a dispatcher records it. See
 * Block\Adminhtml\Order\View\Consignment::isApplicable().
 */
class ConsignmentPolicy
{
    /** @var array<int, bool> depot id => does its network carry with a driver */
    private array $memo = [];

    public function __construct(
        private readonly FulfilmentChannel $channel,
        private readonly OrderDestination $destination,
        private readonly LocationCatalog $locations,
        private readonly DepotRepository $depots,
        private readonly OperatorRepository $operators
    ) {
    }

    /**
     * True when the driver-and-vehicle record applies to this order.
     */
    public function requiresConsignment(?OrderInterface $order): bool
    {
        if (!$this->channel->isDepot($order)) {
            return false;
        }

        $depotId = $this->destination->getLocationId($order);

        return $depotId !== null && $this->depotCarriesWithDriver($depotId);
    }

    /**
     * Does this depot's transport network carry with a named driver?
     *
     * ===========================================================================
     * TWO SOURCES, AND THE SECOND ONE IS NOT AN OPTIMISATION IN REVERSE
     * ===========================================================================
     * The cached catalogue is the fast path and answers almost every call: it is
     * one cache read for a list that is already loaded for the checkout, and the
     * flag rides on the depot row so no second lookup is needed.
     *
     * But that catalogue publishes ENABLED locations only — correctly, because
     * its other job is to decide what a shopper may choose. An order placed
     * against a depot that has since been disabled would therefore fall off it,
     * the operator would become unresolvable, and this would answer "no driver"
     * about an order that is at this moment in a vehicle: the dispatcher's panel
     * would vanish and the customer's driver card with it.
     *
     * So a depot the catalogue does not carry is read directly. That costs two
     * loads, on the one order page that needs them, for a case that only arises
     * after an admin retires a station — and it keeps the answer about an
     * EXISTING order independent of whether the place is still on offer to new
     * ones.
     *
     * Memoised by depot id because the order page asks this four times in one
     * render (the panel, the gate's own read, the card, the rail's wording).
     */
    private function depotCarriesWithDriver(int $depotId): bool
    {
        if (isset($this->memo[$depotId])) {
            return $this->memo[$depotId];
        }

        $depot = $this->locations->getDepotById($depotId);

        if ($depot !== null) {
            return $this->memo[$depotId] = ($depot['requires_consignment'] ?? false) === true;
        }

        return $this->memo[$depotId] = $this->readFromRecord($depotId);
    }

    /**
     * The flag for a depot the storefront catalogue no longer lists.
     *
     * Both lookups are allowed to fail into `false`, which is the safe answer
     * throughout this class: a depot or an operator that has been deleted cannot
     * be asserted to carry with a driver, and treating it as a self-collect
     * station asks for no data and blocks no dispatch.
     */
    private function readFromRecord(int $depotId): bool
    {
        try {
            $operatorId = (int) $this->depots->getById($depotId)->getData('operator_id');
        } catch (NoSuchEntityException) {
            return false;
        }

        if ($operatorId <= 0) {
            return false;
        }

        try {
            return (bool) $this->operators->getById($operatorId)->getData('requires_consignment');
        } catch (NoSuchEntityException) {
            return false;
        }
    }

    /**
     * A depot order that behaves like a branch collection: it is collected from
     * a station, and nobody carries it there by name.
     *
     * Stated as its own method because two callers ask it the positive way
     * round — the tracking rail, which must not tell such a shopper their order
     * is "with the driver", and the storefront card, which must not render.
     */
    public function isSelfCollectDepot(?OrderInterface $order): bool
    {
        return $this->channel->isDepot($order) && !$this->requiresConsignment($order);
    }
}
