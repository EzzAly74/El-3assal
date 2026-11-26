<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Plugin\Product;

use Magento\Catalog\Block\Product\View\Gallery;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\Catalog\Plugin\Product\MainImageFirstInGallery;

class MainImageFirstInGalleryTest extends TestCase
{
    private MainImageFirstInGallery $plugin;

    private Gallery $gallery;

    protected function setUp(): void
    {
        $this->plugin = new MainImageFirstInGallery($this->createMock(LoggerInterface::class));
        $this->gallery = $this->createMock(Gallery::class);
    }

    /**
     * The live product 3799: base image stored at position 3.
     */
    public function testMovesMainImageToTheFrontKeepingTheRestInOrder(): void
    {
        $json = json_encode([
            ['img' => '3799_2.png', 'position' => '1', 'isMain' => false],
            ['img' => '3799_3.png', 'position' => '2', 'isMain' => false],
            ['img' => '3799_1.png', 'position' => '3', 'isMain' => true],
        ]);

        $items = json_decode($this->plugin->afterGetGalleryImagesJson($this->gallery, $json), true);

        self::assertSame(['3799_1.png', '3799_2.png', '3799_3.png'], array_column($items, 'img'));
        self::assertTrue($items[0]['isMain']);
    }

    public function testLeavesJsonUntouchedWhenMainIsAlreadyFirst(): void
    {
        $json = json_encode([
            ['img' => 'a.png', 'isMain' => true],
            ['img' => 'b.png', 'isMain' => false],
        ]);

        self::assertSame($json, $this->plugin->afterGetGalleryImagesJson($this->gallery, $json));
    }

    public function testLeavesJsonUntouchedWhenNothingIsMain(): void
    {
        $json = json_encode([
            ['img' => 'a.png', 'isMain' => false],
            ['img' => 'b.png', 'isMain' => false],
        ]);

        self::assertSame($json, $this->plugin->afterGetGalleryImagesJson($this->gallery, $json));
    }

    public function testKeepsUnicodeAndSlashesReadable(): void
    {
        $json = json_encode([
            ['img' => 'https://x/a.png', 'caption' => 'مروحة', 'isMain' => false],
            ['img' => 'https://x/b.png', 'caption' => 'مروحة', 'isMain' => true],
        ]);

        $out = $this->plugin->afterGetGalleryImagesJson($this->gallery, $json);

        self::assertStringContainsString('"https://x/b.png"', $out);
        self::assertStringContainsString('مروحة', $out);
    }

    public function testReturnsMalformedJsonUnchanged(): void
    {
        self::assertSame('{oops', $this->plugin->afterGetGalleryImagesJson($this->gallery, '{oops'));
    }
}
