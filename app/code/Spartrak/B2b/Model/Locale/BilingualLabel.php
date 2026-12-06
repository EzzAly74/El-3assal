<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Locale;

use Magento\Framework\Locale\ResolverInterface;

/**
 * Picks the English or the Arabic column of admin-entered bilingual content
 * for the current locale.
 *
 * The project stores bilingual admin content as two columns (`*_en`, `*_ar`);
 * see Spartrak_Homepage's schema. On the storefront ResolverInterface answers
 * with the store view's locale, in the admin with the user's interface locale,
 * so the same call is right in both areas.
 */
class BilingualLabel
{
    public function __construct(
        private readonly ResolverInterface $localeResolver
    ) {
    }

    public function choose(string $english, string $arabic, string $fallback = ''): string
    {
        $arabicFirst = $this->isArabic();
        $preferred = trim($arabicFirst ? $arabic : $english);

        if ($preferred !== '') {
            return $preferred;
        }

        // The other language beats the code; the code beats nothing at all.
        $other = trim($arabicFirst ? $english : $arabic);

        return $other !== '' ? $other : $fallback;
    }

    public function isArabic(): bool
    {
        return str_starts_with(strtolower((string) $this->localeResolver->getLocale()), 'ar');
    }
}
