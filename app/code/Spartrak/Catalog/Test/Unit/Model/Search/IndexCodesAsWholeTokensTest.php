<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\Search;

use Magento\CatalogSearch\Model\Search\Request\MatchQueriesModifier;
use Magento\Elasticsearch\Model\Adapter\FieldMapper\CopySearchableFieldsToSearchField;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Model\Search\IndexCodesAsWholeTokens;

/**
 * @covers \Spartrak\Catalog\Model\Search\IndexCodesAsWholeTokens
 */
class IndexCodesAsWholeTokensTest extends TestCase
{
    private const CODES = ['item_code', 'item_code_2'];

    /**
     * The shape StaticField writes for a searchable text attribute.
     *
     * @return array<string, array<string, mixed>>
     */
    private function mapping(): array
    {
        return [
            'item_code' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'item_code_2' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'name' => ['type' => 'text'],
            'sku' => ['type' => 'text', 'analyzer' => 'sku'],
            'brand' => ['type' => 'integer'],
        ];
    }

    public function testBothCodesGetCoresSkuAnalyzerAndNothingElseChanges(): void
    {
        $before = $this->mapping();
        $after = (new IndexCodesAsWholeTokens(self::CODES))->process($before);

        self::assertSame('sku', $after['item_code']['analyzer']);
        self::assertSame('sku', $after['item_code_2']['analyzer']);
        self::assertSame($before['item_code']['fields'], $after['item_code']['fields']);
        self::assertSame($before['name'], $after['name'], 'other text fields keep the word analyzer');
        self::assertSame($before['brand'], $after['brand']);
    }

    public function testANonTextFieldIsNeverGivenAnAnalyzer(): void
    {
        $after = (new IndexCodesAsWholeTokens(['item_code']))->process([
            'item_code' => ['type' => 'keyword'],
        ]);

        self::assertArrayNotHasKey('analyzer', $after['item_code']);
    }

    public function testAMissingFieldIsNotInvented(): void
    {
        $after = (new IndexCodesAsWholeTokens(self::CODES))->process(['name' => ['type' => 'text']]);

        self::assertSame(['name' => ['type' => 'text']], $after);
    }

    public function testItComposesWithCoresOwnPreprocessor(): void
    {
        // Core's, run after ours as SearchClient may: the copy_to it adds and
        // the analyzer this adds sit side by side on the same definition.
        $after = (new CopySearchableFieldsToSearchField())->process(
            (new IndexCodesAsWholeTokens(self::CODES))->process($this->mapping())
        );

        self::assertSame('sku', $after['item_code']['analyzer']);
        self::assertSame(['_search'], $after['item_code']['copy_to']);
    }

    public function testThePrefixHalfAttachesSkuPrefixSearchThroughCoresModifier(): void
    {
        // The same `queries` argument etc/di.xml gives core's modifier.
        $modifier = new MatchQueriesModifier([
            'partial_search' => [
                'item_code' => ['analyzer' => 'sku_prefix_search'],
                'item_code_2' => ['analyzer' => 'sku_prefix_search'],
            ],
        ]);

        $request = $modifier->modify([
            'quick_search_container' => [
                'queries' => [
                    'partial_search' => [
                        'match' => [
                            ['field' => 'name', 'matchCondition' => 'match_phrase_prefix'],
                            ['field' => 'item_code', 'matchCondition' => 'match_phrase_prefix'],
                            ['field' => 'item_code_2', 'matchCondition' => 'match_phrase_prefix'],
                        ],
                    ],
                ],
            ],
        ]);

        $matches = $request['quick_search_container']['queries']['partial_search']['match'];
        self::assertArrayNotHasKey('analyzer', $matches[0]);
        self::assertSame('sku_prefix_search', $matches[1]['analyzer']);
        self::assertSame('sku_prefix_search', $matches[2]['analyzer']);
    }
}
