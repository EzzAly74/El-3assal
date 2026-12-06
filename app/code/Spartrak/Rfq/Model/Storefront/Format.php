<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Storefront;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * How the quotation pages print a date and an amount.
 *
 * Dates: "22 نوفمبر 2026", the store's timezone and locale, English digits
 * (`@numbers=latn`) — the client's rule, as on «حساب الأعمال».
 * Money: through PriceCurrencyInterface, where Spartrak_Locale's Latin-digit
 * rule applies, so a quotation reads like every other price on the site.
 */
class Format
{
    public function __construct(
        private readonly TimezoneInterface $timezone,
        private readonly ResolverInterface $localeResolver,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    public function date(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '';
        }

        try {
            $date = $this->timezone->date(new \DateTime($utc, new \DateTimeZone('UTC')));
        } catch (\Exception) {
            return '';
        }

        $formatter = new \IntlDateFormatter(
            $this->localeResolver->getLocale() . '@numbers=latn',
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
            \IntlDateFormatter::GREGORIAN,
            'd MMMM y'
        );

        return (string) $formatter->format($date);
    }

    /**
     * A calendar date (no time, no timezone shift), e.g. a coupon's expiry.
     */
    public function day(?string $ymd): string
    {
        if ($ymd === null || $ymd === '') {
            return '';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10), new \DateTimeZone('UTC'));

        if ($date === false) {
            return '';
        }

        $formatter = new \IntlDateFormatter(
            $this->localeResolver->getLocale() . '@numbers=latn',
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            'UTC',
            \IntlDateFormatter::GREGORIAN,
            'd MMMM y'
        );

        return (string) $formatter->format($date);
    }

    public function money(float $amount): string
    {
        return $this->priceCurrency->format($amount, false);
    }

    /**
     * A plain number with two decimals and thousands separators — the table
     * cells, whose currency is in the column head («سعر القطعة (ج.م)»).
     */
    public function number(float $amount): string
    {
        return number_format($amount, 2, '.', ',');
    }

    /**
     * "10%" or "5.5%": no trailing zeros.
     */
    public function percent(float $percent): string
    {
        return rtrim(rtrim(sprintf('%.2F', $percent), '0'), '.') . '%';
    }

    public function quantity(float $qty): string
    {
        return rtrim(rtrim(sprintf('%.4F', $qty), '0'), '.');
    }
}
