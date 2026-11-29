<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\Locale\ResolverInterface;
use Spartrak\B2bPricing\Model\Tier;

/**
 * A tier's name in the language the signed-in admin works in.
 *
 * The tier carries name_en and name_ar as two columns (the project's
 * convention for bilingual admin content — see Spartrak_Homepage's schema
 * for why two columns rather than a store-value table). This is the one
 * place that chooses between them, so a grid column, a mass-action label and
 * a page title cannot each pick differently.
 *
 * In the adminhtml area ResolverInterface IS the backend resolver, which
 * applies the user's own Interface Locale — the same mechanism
 * Spartrak_DataTransfer's AdminLanguage uses to decide which way its sheets
 * read.
 */
class TierLabel
{
    public function __construct(
        private readonly ResolverInterface $localeResolver
    ) {
    }

    public function for(Tier $tier): string
    {
        return $this->fromNames(
            (string) $tier->getData('name_en'),
            (string) $tier->getData('name_ar'),
            (string) $tier->getCode()
        );
    }

    /**
     * The same choice from raw values, for callers holding a row rather than
     * an entity.
     */
    public function fromNames(string $english, string $arabic, string $fallback = ''): string
    {
        $preferred = $this->isArabic() ? $arabic : $english;

        if (trim($preferred) !== '') {
            return $preferred;
        }

        // Either language may be blank on a row written before both became
        // required. The other language beats the code; the code beats
        // nothing at all.
        $other = $this->isArabic() ? $english : $arabic;

        return trim($other) !== '' ? $other : $fallback;
    }

    private function isArabic(): bool
    {
        return str_starts_with(strtolower((string) $this->localeResolver->getLocale()), 'ar');
    }
}
