<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model;

use Magento\Framework\UrlInterface;

/**
 * The storefront destination for "everything carrying this attribute option".
 *
 * Extracted from ViewModel\BrandNavigation when the cascade finder's Model
 * field needed the same destination for `model` that the header already built
 * for `brand`. One rule, one place: when a dedicated landing route exists,
 * only this class changes.
 *
 * Two parameters, deliberately:
 *   q      — the option LABEL. This catalog's search is attribute-aware by
 *            design (catalog/SEARCH-SPEC.md), so the label alone already
 *            resolves to that option's products, and catalogsearch/result
 *            cannot render without a term.
 *   <code> — the attribute code carrying the OPTION ID, which is what
 *            Magento's layered navigation reads. This turns the result into a
 *            real attribute filter rather than a text-relevance guess, and it
 *            is the same parameter the PLP's own filter produces.
 *
 * Spartrak_Search's Plugin\Layer\HideFiltersRestatingQuery depends on the two
 * strings being built together here: it hides the filter chip whose label IS
 * the term, because removing it could never leave the option's listing.
 *
 * Uses catalogsearch/result because no dedicated brand landing route exists
 * yet, nor a model one — the Module 2 dependency documented in the theme's
 * topmenu.phtml.
 */
class AttributeFilterUrl
{
    public function __construct(
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * $optionId is intentionally untyped-then-cast rather than declared
     * `string`: option ids arrive from EAV as either int or string depending
     * on the source model, and under declare(strict_types=1) a `string`
     * parameter turns that harmless variance into a fatal TypeError (which is
     * how BrandNavigation crashed on first deploy). Casting inside is the
     * tolerant boundary; callers should not have to know.
     *
     * @param int|string $optionId
     */
    public function build(string $attributeCode, string $label, $optionId): string
    {
        return $this->urlBuilder->getUrl(
            'catalogsearch/result',
            [
                '_query' => [
                    'q' => $label,
                    $attributeCode => (string) $optionId,
                ],
            ]
        );
    }
}
