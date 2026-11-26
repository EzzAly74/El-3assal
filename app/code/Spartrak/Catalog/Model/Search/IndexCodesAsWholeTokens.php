<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\Search;

use Magento\Elasticsearch\Model\Adapter\FieldsMappingPreprocessorInterface;

/**
 * Indexes the product CODES (Item Code, Item Code 2) the way core indexes SKU:
 * as one whole token, not as words.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * Searching `SFT-13991` in the header returned two products: the one whose
 * code is SFT-13991, and the one whose code is SFT-13990.
 *
 * The codes were mapped as ordinary text, so the default analyzer split
 * `SFT-13990` into the words `sft` and `13990`, and the quick search's `match`
 * on the field is satisfied by ANY shared word. Every product whose code
 * starts with `SFT-` matched every `SFT-` query on `sft` alone. For a field
 * whose whole purpose is to identify one product, that is simply wrong.
 *
 * ===========================================================================
 * CORE'S OWN ANSWER, REUSED
 * ===========================================================================
 * SKU has exactly this problem and core solves it in two halves:
 *
 *   index    the `sku` analyzer — keyword tokenizer + lowercase + folding — so
 *            `SFT-13990` is ONE token, `sft-13990`
 *            (Elasticsearch\Model\Adapter\Index\Builder; StaticField assigns
 *            it to `sku` only, by name)
 *   prefix   `sku_prefix_search` on the partial_search match, so typing
 *            `SFT-139` still finds every code that STARTS with it
 *            (CatalogSearch\Model\Search\Request\MatchQueriesModifier)
 *
 * This preprocessor is the index half for the configured code fields; the
 * prefix half is etc/di.xml on MatchQueriesModifier. The analyzers are core's
 * and already in every index — nothing new is defined.
 *
 * Plugged into Magento\OpenSearch\Model\SearchClient's
 * `fieldsMappingPreprocessors`, the same list core uses to add `_search`, so
 * it applies wherever the mapping is written.
 *
 * Only a `text` field takes an analyzer, so any other type is left alone.
 *
 * A field's analyzer cannot be changed on an existing index: it takes effect
 * at the next FULL reindex of catalogsearch_fulltext, which builds a fresh
 * index with this mapping.
 */
class IndexCodesAsWholeTokens implements FieldsMappingPreprocessorInterface
{
    /**
     * Core's analyzer name (Elasticsearch\Model\Adapter\Index\Builder).
     */
    private const SKU_ANALYZER = 'sku';

    /**
     * @param string[] $fields index field names to treat as codes
     */
    public function __construct(
        private readonly array $fields = []
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $mapping
     * @return array<string, array<string, mixed>>
     */
    public function process(array $mapping): array
    {
        foreach ($this->fields as $field) {
            if (($mapping[$field]['type'] ?? null) === 'text') {
                $mapping[$field]['analyzer'] = self::SKU_ANALYZER;
            }
        }

        return $mapping;
    }
}
