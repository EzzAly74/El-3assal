<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Photo;

use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\Write;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\File\WriteFactory;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Photo\PhotoRules;
use Spartrak\DataTransfer\Model\Photo\PhotoStore;

/**
 * A real media folder on disk and real images: "stored once", "reused",
 * "never overwritten" and "stored as what it is" are facts about files, so
 * they are tested on files.
 *
 * @covers \Spartrak\DataTransfer\Model\Photo\PhotoStore
 */
class PhotoStoreTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/spartrak-store-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/media', 0777, true);
        mkdir($this->root . '/batch', 0777, true);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->root);
    }

    public function testAPhotoIsStoredOnceInMagentosDispersionFolder(): void
    {
        $source = $this->batchFile('piston.webp', $this->webp(10));
        $store = $this->store();

        self::assertSame('/p/i/piston.webp', $store->store($source, 'piston.webp'));
        self::assertFileEquals($source, $this->root . '/media/catalog/product/p/i/piston.webp');
        // Asked again in the same upload: the same file, nothing copied twice.
        self::assertSame('/p/i/piston.webp', $store->store($source, 'piston.webp'));
        self::assertCount(1, glob($this->root . '/media/catalog/product/p/i/*') ?: []);
    }

    public function testTheSameImageAlreadyStoredIsReused(): void
    {
        $this->mediaFile('p/i/piston.webp', $this->webp(10));

        self::assertSame('/p/i/piston.webp', $this->store()->store($this->batchFile('piston.webp', $this->webp(10)), 'piston.webp'));
        self::assertCount(1, glob($this->root . '/media/catalog/product/p/i/*') ?: []);
    }

    public function testADifferentImageOfTheSameNameIsNeverOverwritten(): void
    {
        $old = $this->webp(10);
        $new = $this->webp(200);
        $this->mediaFile('p/i/piston.webp', $old);

        $path = $this->store()->store($this->batchFile('piston.webp', $new), 'piston.webp');

        self::assertSame('/p/i/piston_1.webp', $path);
        self::assertSame($old, file_get_contents($this->root . '/media/catalog/product/p/i/piston.webp'));
        self::assertSame($new, file_get_contents($this->root . '/media/catalog/product/p/i/piston_1.webp'));
    }

    public function testAJpegUploadedAsPngIsStoredAsJpg(): void
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $path = $this->store()->store($this->batchFile('9046_1.png', $jpeg), '9046_1.png');

        self::assertSame('/9/0/9046_1.jpg', $path);
        self::assertSame(IMAGETYPE_JPEG, getimagesize($this->root . '/media/catalog/product/9/0/9046_1.jpg')[2] ?? null);
    }

    private function store(): PhotoStore
    {
        $media = new Write($this->createMock(WriteFactory::class), new File(), $this->root . '/media');
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($media);

        // The real naming rule; its store-configuration lookups are not used here.
        $rules = $this->getMockBuilder(PhotoRules::class)->disableOriginalConstructor()->onlyMethods([])->getMock();

        return new PhotoStore($filesystem, $rules);
    }

    /**
     * A tiny real WebP, its pixels coloured by $red so two calls can differ.
     */
    private function webp(int $red): string
    {
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, 40, 40));
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }

    private function batchFile(string $name, string $content): string
    {
        file_put_contents($this->root . '/batch/' . $name, $content);

        return $this->root . '/batch/' . $name;
    }

    private function mediaFile(string $relative, string $content): void
    {
        $path = $this->root . '/media/catalog/product/' . $relative;
        is_dir(dirname($path)) || mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
    }
}
