<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Spartrak\PickupLocation\Api\ConsignmentRepositoryInterface;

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
 *
 * ===========================================================================
 * TWO QUESTIONS, NOT ONE — AND CONFLATING THEM HID A RECORDED DRIVER
 * ===========================================================================
 * REPORTED DEFECT (`موقف مخصص`): a shopper adds their own depot at checkout
 * (Model\CustomDepot), the dispatcher fills in the driver, the plate and the
 * vehicle photo in the admin panel and saves — and the customer's order page
 * shows no driver card at all and describes the order in the BRANCH channel's
 * words (`جاهز للاستلام`), as though nobody were carrying it.
 *
 * The cause: a customer-added depot has NO depot id by construction, so
 * `requiresConsignment()` answered false, and every customer-facing screen —
 * the card, the tracking rail's station 2, the dispatch band, the admin's
 * status dropdown — read that one boolean. The order travelled with a named
 * driver whose details were sitting in the database, and the page said it did
 * not.
 *
 * They are two different questions and only one of them is about a network:
 *
 *   requiresConsignment()  MUST the dispatcher supply a driver before this
 *                          order may go out? A rule about the operator's
 *                          network, and the gate that enforces it. A station
 *                          nobody has a record of cannot be asserted to need
 *                          one, so this stays false for a customer-added
 *                          depot — the panel offers the fields and blocks
 *                          nothing.
 *   carriesWithDriver()    IS this order travelling with a named driver? True
 *                          when the network says so, AND true when somebody
 *                          has actually recorded one. The customer's screens
 *                          ask this, because a recorded driver is a fact about
 *                          this shipment, not a question about a network.
 *
 * So a driver that exists is always shown, whatever the station's paperwork
 * says — and the fix is not specific to custom depots: it also covers a depot
 * whose operator flag is off but which a dispatcher drove anyway, and a depot
 * deleted from the network after the order was placed.
 */
class ConsignmentPolicy
{
    /** @var array<int, bool> depot id => does its network carry with a driver */
    private array $memo = [];

    /** @var array<int, bool> order id => is a driver recorded and complete */
    private array $recorded = [];

    public function __construct(
        private readonly FulfilmentChannel $channel,
        private readonly OrderDestination $destination,
        private readonly LocationCatalog $locations,
        private readonly DepotRepository $depots,
        private readonly OperatorRepository $operators,
        private readonly ConsignmentRepositoryInterface $consignments
    ) {
    }

    /**
     * MUST a driver and vehicle be recorded before this order may be
     * dispatched? The gate's question — a rule about the transport network.
     *
     * Deliberately NOT the question the customer's screens ask: see the class
     * header, and carriesWithDriver() below.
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
     * IS this order travelling with a named driver the customer can ring?
     *
     * The network's rule OR a driver somebody actually recorded. The second
     * arm is what makes a customer-added depot work: it has no depot record to
     * ask, so the only honest evidence is the consignment itself — a real
     * person and a real phone number written down by a dispatcher looking at
     * the order.
     *
     * ===========================================================================
     * WHY NOT `isComplete()` — THE FIVE-FIELD TEST IS THE GATE'S, NOT THIS ONE'S
     * ===========================================================================
     * This asked `isComplete()` first, and that was the same mistake one level
     * down. `isComplete()` demands all five fields because
     * Model\ConsignmentRequirements says a DRIVER NETWORK's dispatch may not
     * proceed without them. On a customer-added depot the panel itself offers
     * those fields as OPTIONAL — `requiresDriver()` is false, so the From
     * station and the vehicle photo are not asked for — and a dispatcher who
     * fills in the name, the number and the plate and leaves the rest has done
     * exactly what the screen told them to.
     *
     * Requiring five fields there meant the card stayed hidden on a form the
     * admin had completed, which is the original defect wearing a different
     * hat: a rule about what is REQUIRED deciding what is TRUE.
     *
     * NAME AND PHONE, BOTH. §5 puts the phone first because it is the only
     * actionable item on the card — but a number with nobody's name attached
     * asks the customer to ring a stranger they cannot ask for. Below that
     * there is no card worth drawing, and `isSelfCollectDepot()` is the honest
     * answer. Everything else the dispatcher filled in is shown if it is there
     * and left out if it is not; the template draws no blank rows.
     *
     * Memoised per order: the order page asks this four times in one render.
     * The repository caches the row itself, including "asked, and there is
     * none", so a delivery or branch order costs nothing here at all — it
     * never reaches the lookup.
     */
    public function carriesWithDriver(?OrderInterface $order): bool
    {
        if (!$this->channel->isDepot($order)) {
            return false;
        }

        if ($this->requiresConsignment($order)) {
            return true;
        }

        return $this->hasRecordedDriver($order);
    }

    /**
     * Is there a driver the customer can actually ring on this order?
     *
     * A name and a number. See carriesWithDriver() for why this is NOT
     * `isComplete()`.
     *
     * @param OrderInterface $order a depot order; callers test the channel first
     */
    private function hasRecordedDriver(OrderInterface $order): bool
    {
        $orderId = (int) $order->getEntityId();

        if ($orderId === 0) {
            // An order mid-placement has no row yet, and asking for one with a
            // zero id would be a query that can only return nothing.
            return false;
        }

        if (isset($this->recorded[$orderId])) {
            return $this->recorded[$orderId];
        }

        $consignment = $this->consignments->getByOrderId($orderId);

        return $this->recorded[$orderId] = $consignment !== null
            && trim($consignment->getDriverName()) !== ''
            && trim($consignment->getDriverPhone()) !== '';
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
     * Stated as its own method because several callers ask it the positive way
     * round — the tracking rail, which must not tell such a shopper their order
     * is "with the driver"; the dispatch band above it; the admin's station-2
     * status (Model\ChannelStatusPolicy); and the method document, which exists
     * for exactly the orders with no driver card.
     *
     * The negative of carriesWithDriver(), NOT of requiresConsignment(): an
     * order with a recorded driver is not self-collect, whatever its station's
     * paperwork says. That one word is the `موقف مخصص` defect in the class
     * header — this method answered "yes, self-collect" about an order whose
     * driver was already on the screen the dispatcher had just saved.
     */
    public function isSelfCollectDepot(?OrderInterface $order): bool
    {
        return $this->channel->isDepot($order) && !$this->carriesWithDriver($order);
    }
}
