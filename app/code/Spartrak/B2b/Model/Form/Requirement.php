<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Form;

use Magento\Framework\Phrase;

/**
 * How an admin-configured part of the application applies to one account
 * type: not asked, asked but optional, or required.
 *
 * One vocabulary for both of the client's dynamic rules (2026-12-02): the
 * registration-number fields (config, FieldRequirements) and the documents
 * (the document-type entity). Two separate yes/no flags ("show", "required")
 * would allow the meaningless "hidden but required"; three states cannot.
 */
final class Requirement
{
    public const HIDDEN = 'hidden';

    public const OPTIONAL = 'optional';

    public const REQUIRED = 'required';

    private function __construct()
    {
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [self::HIDDEN, self::OPTIONAL, self::REQUIRED];
    }

    /**
     * Normalise a stored value. Anything unknown is HIDDEN: a typo in config
     * must never put a field in front of shoppers, let alone make it required.
     */
    public static function from(mixed $value): string
    {
        return is_string($value) && in_array($value, self::all(), true) ? $value : self::HIDDEN;
    }

    public static function isShown(string $requirement): bool
    {
        return $requirement !== self::HIDDEN;
    }

    public static function label(string $value): Phrase
    {
        return match ($value) {
            self::OPTIONAL => __('Shown, optional'),
            self::REQUIRED => __('Shown, required'),
            default => __('Not asked'),
        };
    }
}
