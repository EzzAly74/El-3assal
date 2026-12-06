<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Form;

use Magento\Framework\Phrase;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * The three registration numbers whose presence the admin controls per
 * account type (client rule 1, 2026-12-02): السجل التجاري, البطاقة الضريبية and
 * رقم التفويض.
 *
 * WHAT IS DYNAMIC AND WHAT IS NOT
 * ===============================
 * Whether each field is asked, and whether it is required, is configuration
 * (FieldRequirements). WHAT a valid value looks like is not: a tax card number
 * is nine digits (Figma 1618:52193, "رقم البطاقة الضريبية ٩ أرقام") whatever an
 * admin ticks, and a rule like that belongs next to the field's definition
 * rather than in a config screen where it can be set to nonsense.
 */
final class RegistrationField
{
    public const COMMERCIAL_REGISTER = 'commercial_register';

    public const TAX_CARD = 'tax_card';

    public const AUTHORIZATION_NUMBER = 'authorization_number';

    /**
     * Field => [customer attribute, pattern the ASCII-normalised value must match].
     *
     * The commercial register's length differs by governorate office, so it
     * is digits only, bounded for storage. The authorization number has no
     * published format; it is length-bounded free text.
     */
    private const DEFINITIONS = [
        self::COMMERCIAL_REGISTER => [Attributes::COMMERCIAL_REGISTER, '/^\d{1,20}$/'],
        self::TAX_CARD => [Attributes::TAX_ID, '/^\d{9}$/'],
        self::AUTHORIZATION_NUMBER => [Attributes::AUTHORIZATION_NUMBER, '/^[\p{L}\p{N}\/\- ]{1,64}$/u'],
    ];

    private function __construct()
    {
    }

    /**
     * In the order Figma lays them out (Step 3: register, then tax card).
     *
     * @return string[]
     */
    public static function all(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    public static function attribute(string $field): string
    {
        return self::DEFINITIONS[$field][0];
    }

    public static function isValidValue(string $field, string $value): bool
    {
        return preg_match(self::DEFINITIONS[$field][1], $value) === 1;
    }

    public static function label(string $field): Phrase
    {
        return match ($field) {
            self::COMMERCIAL_REGISTER => __('Commercial register number'),
            self::TAX_CARD => __('Tax card number'),
            default => __('Authorization number'),
        };
    }

    /**
     * The message for a value that fails isValidValue().
     */
    public static function formatError(string $field): Phrase
    {
        return match ($field) {
            self::TAX_CARD => __('The tax card number is 9 digits.'),
            self::COMMERCIAL_REGISTER => __('The commercial register number must contain digits only.'),
            default => __('Please enter a valid authorization number.'),
        };
    }

    /**
     * Whether the field accepts digits only — drives `inputmode="numeric"`.
     */
    public static function isNumeric(string $field): bool
    {
        return $field !== self::AUTHORIZATION_NUMBER;
    }
}
