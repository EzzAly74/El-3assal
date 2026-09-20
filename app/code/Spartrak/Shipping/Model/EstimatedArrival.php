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
 * ONE SETTING, EVERY ORDER
 * ===========================================================================
 * Stores > Configuration > Sales > Delivery Methods > **Estimated Arrival**.
 * The merchant types a number of working days; every order shows that many
 * days counted forward from the day it was placed.
 *
 *     arrival = order placed at + the configured working days
 *
 * IT USED TO BE PER SHIPPING METHOD, reading the same two-integer window the
 * checkout prints on each delivery row, and it was the wrong shape twice over.
 * It silently produced NOTHING for any carrier whose fields nobody had filled
 * — which is how `مقدر الوصول` came to be missing from the order page while
 * looking like working code — and it tied the promise on the order page to a
 * label on the checkout row, so a merchant could not change one without moving
 * the other.
 *
 * The checkout row keeps its own per-method window (see Model\DeliveryWindow,
 * which is what `شحن عادي ٥-٧ أيام عمل` is drawn from). They are separate
 * because they are separate promises: the row is what a shopper compares
 * BEFORE choosing, this is what their placed order says. Nothing here reads
 * that window any more.
 *
 * ===========================================================================
 * WORKING DAYS, AND WHERE THE WEEKEND COMES FROM
 * ===========================================================================
 * The setting is in WORKING days — the Figma string "٥–٧ أيام عمل" is — which
 * is useless without knowing which days are not working days.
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
 * Returned when the field is empty. A merchant who has stated no window has
 * made no promise, and the templates omit the line entirely rather than print a
 * guess — clearing the field is how you turn the line off.
 */
class EstimatedArrival
{
    /**
     * The one field. Under `carriers` because that section is Delivery Methods,
     * which is where a merchant looks for a delivery promise — NOT because this
     * is a carrier. Magento\Shipping\Model\Config ignores a group with no
     * `model` node, so nothing tries to instantiate it as one.
     */
    private const XML_PATH_DAYS = 'carriers/spartrak_estimated_arrival/days';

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
        $storeId = (int) $order->getStoreId();
        $days = $this->configuredDays($storeId);

        if ($days === null) {
            return null;
        }

        $placedAt = $this->placedAt($order);

        if ($placedAt === null) {
            return null;
        }

        return $this->addWorkingDays($placedAt, $days, $storeId);
    }

    /**
     * The merchant's number of working days, or null when they have not set one.
     *
     * Zero and negative are treated as unset rather than as "arrives today":
     * they are what an emptied field with something odd left in it looks like,
     * and a promise nobody typed should not be printed.
     */
    private function configuredDays(int $storeId): ?int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_DAYS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $days = (int) $value;

        return $days > 0 ? $days : null;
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
