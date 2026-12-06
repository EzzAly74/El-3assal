<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\Exception\LocalizedException;

/**
 * The one reading of a number typed by the sales team or found in a sheet:
 * Arabic-Indic digits, the Arabic decimal and thousands separators, Latin
 * thousands commas and spaces are all accepted. Shared by the pricing form
 * (Model\Admin\Pricing) and the sheet import (Model\Admin\SheetImport) so a
 * figure means the same thing whichever way it arrived.
 */
class Number
{
    /** Four decimals, matching every price and quantity column. */
    public const SCALE = 4;

    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '٫' => '.', '٬' => '', ',' => '', ' ' => '', "\u{00A0}" => '',
    ];

    /**
     * @throws LocalizedException when the value is not a non-negative number
     */
    public function parse(mixed $value): ?float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $value = strtr($value, self::MAP);

        // Excel stores what it shows as 25 as "25" but a computed cell can come
        // back as "2.5E1"; is_numeric() accepts that, the pattern does not.
        if (!preg_match('/^\d+(\.\d+)?$/', $value) && !(is_numeric($value) && (float) $value >= 0)) {
            throw new LocalizedException(__('"%1" is not a number.', $value));
        }

        return round((float) $value, self::SCALE);
    }
}
