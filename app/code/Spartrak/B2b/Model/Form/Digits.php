<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Form;

/**
 * Arabic-Indic and Persian digits → ASCII.
 *
 * Figma fills every numeric field with Arabic-Indic digits (١٨٤٥٢٣,
 * ٥٤٣٢١٨٧٦٠), which is what an Arabic keyboard types. A tax card number is the
 * same number whichever digits it was typed in, so values are normalised
 * BEFORE validation and stored in ASCII: the admin grid search, exports and
 * any later integration then compare like with like.
 */
final class Digits
{
    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    private function __construct()
    {
    }

    public static function toAscii(string $value): string
    {
        return strtr($value, self::MAP);
    }
}
