<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Shipping\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * "مقدر الوصول 30 يوليو 2026" — the estimated arrival date the account section
 * prints on an order card (562:17894), on the order page's header (562:18968)
 * and in its details panel (562:19516).
 *
 * ===========================================================================
 * IT IS DERIVED, NOT STORED
 * ===========================================================================
 * There is no promised-delivery-date column on an order, and adding one would
 * mean a value frozen at checkout that no later change could correct. The date
 * a shopper should read is a function of two things the order already carries:
 * when it was placed, and which shipping method it was placed with.
 *
 *     arrival = order placed at + the method's MAXIMUM window, in working days
 *
 * The maximum rather than the minimum, deliberately. Figma prints one date, not
 * a range, and the one date a merchant can safely put in front of a shopper is
 * the far end of their own promise — under-promise, arrive early. Quoting the
 * near end would make the majority of on-time deliveries look late.
 *
 * ===========================================================================
 * WORKING DAYS, AND WHERE THE WEEKEND COMES FROM
 * ===========================================================================
 * The merchant configures the window in WORKING days — DeliveryWindow's own
 * docblock and the Figma string "٥–٧ أيام عمل" both say so — which is useless
 * without knowing which days are not working days.
 *
 * That setting already exists on the platform: `general/locale/weekend`, edited
 * at Stores > Configuration > General > Locale Options > Weekend, and already
 * consumed by Magento's own calendar widget. Reading it here rather than adding
 * a Spartrak weekend setting means the storefront, the admin calendar and any
 * future working-day rule all agree, and the merchant has one field to change
 * rather than two that can disagree.
 *
 * Core's default for that field is `0,6` (Sunday, Saturday), which is a US
 * week. Spartrak_Shipping's config.xml overrides it to the Egyptian one; see
 * that file.
 *
 * ===========================================================================
 * NULL IS A REAL ANSWER
 * ===========================================================================
 * Returned for any carrier/method pair the merchant has not given a window to
 * — a third-party carrier, or one of ours whose two fields are empty. A
 * merchant who has stated no window has made no promise, and the templates omit
 * the line entirely rather than print a guess. This mirrors
 * DeliveryWindow::get(), which returns null for the same reason.
 *
 * IT IS NO LONGER NULL FOR A PICKUP ORDER. That was this class's own rule
 * rather than the merchant's, and it is gone — see windowFor().
 */
class EstimatedArrival
{
    /**
     * Magento's own path, not one of ours. See the class docblock.
     */
    private const XML_PATH_WEEKEND = 'general/locale/weekend';

    /**
     * A stop, so a misconfigured weekend (every day marked non-working) cannot
     * spin the loop below forever. Seven consecutive non-working days is
     * already impossible for any real week, so reaching this means the setting
     * is broken and no date should be printed at all.
     */
    private const MAX_SKIPPED_DAYS = 7;

    public function __construct(
        private readonly DeliveryWindow $deliveryWindow,
        // Which carrier and which method this order is actually on. NOT
        // Order::getShippingMethod(true) — see windowFor().
        private readonly OrderShippingMethod $shippingMethod,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * The date this order should arrive, in the store's own timezone, or null
     * when no promise was made.
     */
    public function forOrder(OrderInterface $order): ?\DateTimeImmutable
    {
        $window = $this->windowFor($order);

        if ($window === null) {
            return null;
        }

        $placedAt = $this->placedAt($order);

        if ($placedAt === null) {
            return null;
        }

        return $this->addWorkingDays($placedAt, $window['max'], (int) $order->getStoreId());
    }

    /**
     * The configured window for the method this order was actually placed with.
     *
     * ===========================================================================
     * IT ASKS ABOUT THE ORDER'S OWN CARRIER — IT DOES NOT CHECK WHICH ONE IT IS
     * ===========================================================================
     * REPORTED DEFECT: `مقدر الوصول` never appeared on a collection order. This
     * method used to return null for every carrier but `spartrak`, so a shopper
     * collecting from a branch was told when their order was placed and nothing
     * about when it would be there to collect — and the class docblock argued
     * that was correct, on the reasoning that a pickup shopper "has not been
     * promised a delivery date".
     *
     * That reasoning confused the PROMISE with the CHANNEL. A branch order is
     * not instant: the goods have to reach the branch, and the merchant knows
     * roughly how long that takes — which is a promise worth making and the one
     * a shopper actually wants before they set off. The design draws the line on
     * the order page without qualifying it by channel (562:19516).
     *
     * So the carrier test is gone and the WINDOW decides. A carrier the merchant
     * has given two integers to produces an estimate; one they have not still
     * produces null, which is the same "no promise, no date" rule as before —
     * now stated once, in configuration, instead of twice, half of it in a
     * hardcoded carrier code here. See DeliveryWindow for the paths.
     *
     * ===========================================================================
     * AND IT NO LONGER SPLITS THE METHOD STRING WITH CORE'S OWN SPLITTER
     * ===========================================================================
     * SECOND REPORTED DEFECT, same symptom, different cause: after the carrier
     * test was removed, `مقدر الوصول` was STILL missing from every branch and
     * depot order while appearing correctly on courier ones.
     *
     * This method used to call `$order->getShippingMethod(true)`, whose docblock
     * here claimed it was chosen precisely BECAUSE a naive `explode('_')` would
     * misread the pickup carriers. It does not: core's implementation is that
     * explode, with a limit of 2. `spartrak_depot_depot` came back as carrier
     * `spartrak`, method `depot_depot`, so the lookup asked for
     * `carriers/spartrak/depot_depot_days_max` — a path no merchant can ever
     * fill — and the null it produced was read as "no promise made".
     *
     * Model\OrderShippingMethod splits it against the carriers that actually
     * exist, longest prefix first, which is the same prefix rule
     * Spartrak\PickupLocation\Model\PickupType had already been forced to
     * write for the same reason.
     *
     * @return array{min: int, max: int}|null
     */
    private function windowFor(OrderInterface $order): ?array
    {
        $method = $this->shippingMethod->forOrder($order);

        if ($method === null) {
            return null;
        }

        return $this->deliveryWindow->get($method['carrier'], $method['method'], $order->getStoreId());
    }

    /**
     * When the order was placed, as a date in the STORE's timezone.
     *
     * created_at is stored in UTC. An order placed at 01:30 Cairo time is
     * 23:30 UTC the previous day, so counting from the raw value would quote
     * an arrival one day early for every order placed after midnight — the
     * exact class of off-by-one that only shows up in production.
     */
    private function placedAt(OrderInterface $order): ?\DateTimeImmutable
    {
        $createdAt = $order->getCreatedAt();

        if (!$createdAt) {
            return null;
        }

        try {
            $local = $this->timezone->date(new \DateTime($createdAt, new \DateTimeZone('UTC')));
        } catch (\Exception) {
            return null;
        }

        return \DateTimeImmutable::createFromMutable($local)->setTime(0, 0);
    }

    /**
     * Advance by N working days, skipping the store's configured weekend.
     */
    private function addWorkingDays(\DateTimeImmutable $from, int $days, int $storeId): ?\DateTimeImmutable
    {
        $weekend = $this->weekendDays($storeId);
        $date = $from;

        for ($added = 0; $added < $days; $added++) {
            $skipped = 0;

            do {
                $date = $date->modify('+1 day');

                if (++$skipped > self::MAX_SKIPPED_DAYS) {
                    return null;
                }
            } while (in_array((int) $date->format('w'), $weekend, true));
        }

        return $date;
    }

    /**
     * The store's non-working days as PHP `w` numbers (0 = Sunday).
     *
     * Magento stores this field in exactly that numbering — see
     * Magento\Config\Model\Config\Source\Locale\Weekdays, whose option values
     * are 0..6 with Sunday first — so no translation is needed between the
     * config value and `date('w')`.
     *
     * @return int[]
     */
    private function weekendDays(int $storeId): array
    {
        $configured = (string) $this->scopeConfig->getValue(
            self::XML_PATH_WEEKEND,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if (trim($configured) === '') {
            return [];
        }

        $days = [];

        foreach (explode(',', $configured) as $day) {
            $day = trim($day);

            if ($day !== '' && is_numeric($day)) {
                $days[] = (int) $day;
            }
        }

        return $days;
    }
}
