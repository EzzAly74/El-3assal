<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Product;

use Magento\Catalog\Model\Product\Url as ProductUrl;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filter\FilterManager;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Session\SidResolverInterface;
use Magento\Framework\UrlFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Product\Importer;
use Spartrak\DataTransfer\Model\Product\NewProductUrlKey;

/**
 * Runs through the real Product\Url and TranslitUrl, so the keys asserted are
 * the keys Magento's import would build.
 *
 * @covers \Spartrak\DataTransfer\Model\Product\NewProductUrlKey
 */
class NewProductUrlKeyTest extends TestCase
{
    private NewProductUrlKey $urlKey;

    protected function setUp(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        // catalog/seo/product_url_transliteration on, as it ships.
        $config->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $path === 'url/convert' ? null : '1'
        );

        $filter = new class (new TranslitUrl($config)) extends FilterManager {
            public function __construct(private readonly TranslitUrl $translitUrl)
            {
            }

            public function __call($filterAlias, array $arguments = [])
            {
                return $this->translitUrl->filter(...$arguments);
            }
        };

        $this->urlKey = new NewProductUrlKey(new ProductUrl(
            $this->createMock(UrlFactory::class),
            $this->createMock(StoreManagerInterface::class),
            $filter,
            $this->createMock(SidResolverInterface::class),
            $this->createMock(UrlFinderInterface::class),
            [],
            $config
        ));
    }

    /**
     * The sheet rows that failed on 2026-10-21: names that transliterate to the
     * same Latin fragment, or to nothing, now differ by SKU.
     */
    public function testNamesThatTransliterateAlikeGetDistinctKeys(): void
    {
        $keys = [
            $this->urlKey->forRow(['sku' => '105', 'name' => 'طلمبة مياة AUTOPUMP']),
            $this->urlKey->forRow(['sku' => '108', 'name' => 'طلمبة مياة مرسيدس AUTOPUMP']),
            $this->urlKey->forRow(['sku' => '132', 'name' => 'بستم دويتس']),
            $this->urlKey->forRow(['sku' => '144', 'name' => 'طقم دليل صباب']),
        ];

        self::assertSame(['autopump-105', 'autopump-108', '132', '144'], $keys);
    }

    public function testKeepsTheLatinPartOfTheName(): void
    {
        self::assertSame(
            '352-autopump-108',
            $this->urlKey->forRow(['sku' => '108', 'name' => 'طلمبة مياة 352 AUTOPUMP'])
        );
    }

    public function testAMissingOrClearedNameFallsBackToTheSku(): void
    {
        self::assertSame('0001', $this->urlKey->forRow(['sku' => '0001']));
        self::assertSame('0001', $this->urlKey->forRow(['sku' => '0001', 'name' => Importer::EMPTY_VALUE]));
    }
}
