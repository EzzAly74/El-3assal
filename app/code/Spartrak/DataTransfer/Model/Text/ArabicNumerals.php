<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Text;

/**
 * Turns a number an Arabic-keyboard admin typed into one Magento can parse.
 *
 * An Arabic keyboard (and Excel in an Arabic locale) produces Arabic-Indic
 * digits ٠-٩, their Persian forms ۰-۹, the Arabic decimal separator ٫ and the
 * thousands separator ٬. Magento's import reads "١٢٥٠٫٥" as text, so a price
 * typed that way would be refused — or, for a free-text column, stored as a
 * string that no longer compares as a number. Normalised here, only for the
 * columns that ARE numbers or dates; a product NAME is never touched.
 */
class ArabicNumerals
{
    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٫' => '.',
        '٬' => '',
        // Right-to-left / left-to-right marks Excel and phones leave around
        // numbers pasted from an RTL context.
        "\u{200F}" => '', "\u{200E}" => '', "\u{061C}" => '',
    ];

    /**
     * Digits and separators to ASCII. Thousands separators are dropped; a
     * Latin comma inside a number is treated as a thousands separator too
     * (Magento's import expects "1250.5", never "1,250.5").
     */
    public function toNumber(string $value): string
    {
        $value = trim(strtr($value, self::MAP));

        if (preg_match('/^-?[\d,]+(\.\d+)?$/', $value) === 1) {
            return str_replace(',', '', $value);
        }

        return $value;
    }

    /**
     * Digits to ASCII inside a date string ("٢٠٢٦-١٠-٠٧" => "2026-10-07"),
     * leaving its separators alone.
     */
    public function toLatinDigits(string $value): string
    {
        return trim(strtr($value, self::MAP));
    }
}
