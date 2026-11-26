<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Framework\Phrase;
use Spartrak\PickupLocation\Api\Data\ConsignmentInterface;

/**
 * What a `موقف` order still needs before it can be dispatched, BY NAME.
 *
 * ===========================================================================
 * WHY A NAMED LIST AND NOT A BOOLEAN
 * ===========================================================================
 * The rule itself already existed as a boolean — `Consignment::isComplete()` —
 * and the gate that enforces it threw one sentence:
 *
 *     "Add the driver and vehicle details before marking this order out for
 *      delivery."
 *
 * That is the wrong shape for an operational screen. A dispatcher working a
 * queue discovers the refusal AFTER pressing save, as an exception, and is not
 * told which of five fields is empty. On an order where four are filled, the
 * message is actively misleading.
 *
 * So the requirement is expressed once, here, as a list of missing field
 * LABELS, and both consumers read the same list:
 *
 *   Block\Adminhtml\Order\View\Consignment  draws it as a checklist BEFORE the
 *                                           dispatcher acts
 *   Observer\RequireConsignmentBeforeDispatch  names the same fields in the
 *                                           refusal, if they get that far
 *
 * The panel and the gate can therefore never disagree about what is required —
 * which is the failure this class exists to prevent, not a hypothetical one:
 * the two used to be a loop over five getters in one file and a hardcoded
 * sentence in another.
 *
 * `isSatisfied()` delegates to `Consignment::isComplete()` rather than
 * recomputing. That keeps ONE boolean authority, and it fails in the safe
 * direction: if a sixth required field is ever added to `isComplete()` and
 * nobody adds its label here, the gate still gates correctly and the checklist
 * merely does not name the sixth. The reverse — a label with no enforcement —
 * cannot happen.
 *
 * ===========================================================================
 * THE VEHICLE PHOTO IS REQUIRED, AND THAT IS A BUSINESS DECISION
 * ===========================================================================
 * BUSINESS.md section 12, §4 asks for "a photo of the ACTUAL vehicle carrying
 * the shipment, so the customer can identify it in a yard full of
 * near-identical microbuses". The photo is not decoration on this channel: the
 * customer is meeting a stranger at a public station and the plate number alone
 * is a poor way to find one white microbus among thirty. It stays required.
 *
 * ===========================================================================
 * A MISSING DESTINATION IS A WARNING, NOT A BLOCK
 * ===========================================================================
 * `الي الموقف` comes from the customer's checkout choice, not from this form,
 * and it is deliberately NOT in the missing-fields list. When it is absent (see
 * Model\OrderDestination::isKnown) the panel says so prominently and dispatch
 * still proceeds.
 *
 * The reasoning is that the parcel physically has to travel, and the driver's
 * phone number is the customer's real lifeline — withholding the whole dispatch
 * over a bookkeeping column that this module failed to write would punish the
 * customer for our own data fault. The warning is aimed at the one person who
 * can resolve it by picking the phone up.
 *
 * Since §9 question 5 was settled, that person can also RECORD what they are
 * told: the panel's destination field writes an override. It is still not a
 * required field, because the dispatcher may not have reached the customer yet
 * and the vehicle may already be leaving — a rule that stops a dispatch until
 * somebody answers their phone would be a worse rule than the one it replaced.
 */
class ConsignmentRequirements
{
    /**
     * getter => [the form input's name, the label the admin form uses].
     *
     * The labels are the form's own, verbatim, so the checklist and the
     * refusal name fields the dispatcher can actually find on screen. The
     * input names are here so the TEMPLATE and its script read the same list
     * too — a sixth field added below reaches the asterisks, the Save button's
     * enabled state, the checklist and the gate at once, instead of four
     * places that can drift.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    /**
     * The one field the form cannot clear — see isStarted() for why that
     * makes it unable to start the group.
     */
    public const PHOTO_FIELD = 'vehicle_photo';

    private const FIELDS = [
        'getDriverName' => ['driver_name', 'Driver name'],
        'getDriverPhone' => ['driver_phone', 'Driver phone'],
        'getPlateNumber' => ['plate_number', 'Vehicle plate number'],
        'getOriginStation' => ['origin_station', 'From station'],
        'getVehiclePhoto' => ['vehicle_photo', 'Vehicle photo'],
    ];

    /*
     * `appliesTo()` USED TO BE HERE and has been removed rather than corrected.
     *
     * It answered "does the gate apply to this order" as `$channel->isDepot()`,
     * it had no callers — the block and the observer each asked the same
     * question in their own words — and it was wrong in the same way both of
     * them were: `استلام من الموقف` covers several transport networks and only
     * some of them carry with a named driver.
     *
     * Model\ConsignmentPolicy is that question now, with one answer for the
     * admin panel, the dispatch gate, the customer's driver card and the
     * tracking rail's wording. This class is left with what it was actually for:
     * WHICH FIELDS are still missing, once the policy has said they are wanted.
     */

    /**
     * @return array<int, Phrase> the labels of the fields still to be filled,
     *         in the order they appear on the form
     */
    public function getMissing(?ConsignmentInterface $consignment): array
    {
        $missing = [];

        foreach (self::FIELDS as $getter => [, $label]) {
            if ($this->isBlank($consignment, $getter)) {
                $missing[] = __($label);
            }
        }

        return $missing;
    }

    public function isSatisfied(?ConsignmentInterface $consignment): bool
    {
        return $consignment !== null && $consignment->isComplete();
    }

    /**
     * The form's input names with their labels, in the order they appear on
     * screen — for the template's asterisks and the script that keeps the
     * Save button in step with them.
     *
     * @return array<string, Phrase> input name => label
     */
    public function getFields(): array
    {
        $fields = [];

        foreach (self::FIELDS as [$input, $label]) {
            $fields[$input] = __($label);
        }

        return $fields;
    }

    /**
     * Has the dispatcher entered ANY of them?
     *
     * ===========================================================================
     * ALL OR NOTHING, WHERE THE FIELDS ARE OPTIONAL
     * ===========================================================================
     * On a `موقف` whose network carries with a driver the five are simply
     * required and this question does not arise. On the others — a
     * customer-added depot above all — they are optional, because no record
     * says a driver goes there and demanding one could strand a parcel at a
     * station nobody drives to.
     *
     * Optional turned out not to mean "fill in whatever you like". The
     * reported defect: a dispatcher filled the driver's name, phone and plate,
     * left From station empty, saved, and the panel answered "Ready to
     * dispatch" — a consignment that is a driver by any reasonable reading,
     * recorded in a state no screen downstream was written for.
     *
     * So the group is all or nothing: leave every field empty (there is no
     * driver — the parcel waits at the station) or fill every field (there is
     * one). What is refused is the half-way state, which is the only one that
     * means nothing.
     *
     * ===========================================================================
     * THE PHOTO DOES NOT START THE GROUP, AND THAT IS NOT AN EXCEPTION
     * ===========================================================================
     * It is the one field the form cannot empty: the input says "leave empty
     * to keep the current photo", so an untouched file control on an order
     * that already has one is not a statement about anything. If a stored
     * photo could hold the group open, a dispatcher who recorded a driver by
     * mistake could never clear it — every text field blank, the group still
     * "started", and the refusal naming four fields they had just emptied on
     * purpose.
     *
     * So the four TYPED fields decide whether a driver is being recorded, and
     * the photo is required once one is. Clearing them all is then a real
     * answer, and Controller\Adminhtml\Consignment\Save drops the stored
     * photograph with them rather than leaving it orphaned.
     */
    public function isStarted(?ConsignmentInterface $consignment): bool
    {
        foreach (self::FIELDS as $getter => [$input]) {
            if ($input !== self::PHOTO_FIELD && !$this->isBlank($consignment, $getter)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Started and not finished — the one state the form refuses to save where
     * the fields are optional.
     */
    public function isPartiallyFilled(?ConsignmentInterface $consignment): bool
    {
        return $this->isStarted($consignment) && $this->getMissing($consignment) !== [];
    }

    private function isBlank(?ConsignmentInterface $consignment, string $getter): bool
    {
        return $consignment === null || trim((string) $consignment->{$getter}()) === '';
    }

    /**
     * The missing labels as one comma-joined string, for a message.
     */
    public function getMissingAsText(?ConsignmentInterface $consignment): string
    {
        return implode(
            (string) __(', '),
            array_map(static fn (Phrase $label): string => (string) $label, $this->getMissing($consignment))
        );
    }
}
