<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Photo;

use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\Read;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\File\ReadFactory;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Photo\IdenticalPhotos;

/**
 * Real files: "the same image" is a fact about bytes on disk.
 *
 * @covers \Spartrak\DataTransfer\Model\Photo\IdenticalPhotos
 */
class IdenticalPhotosTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/spartrak-identical-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/media/catalog/product/o/i', 0777, true);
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

    public function testTheSameImageStoredUnderTheSameNameIsFound(): void
    {
        $this->stored('o/i/oil-cooler.webp', 'COOLER');
        $upload = $this->upload('oil-cooler.webp', 'COOLER');

        $found = $this->finder()->find(['oil-cooler.webp' => $upload], ['0001' => ['base_image' => '/o/i/oil-cooler.webp']]);

        self::assertSame(['oil-cooler.webp' => ['/o/i/oil-cooler.webp']], $found);
    }

    public function testAStoredCopyWithTheUploadersNumberSuffixIsFound(): void
    {
        $this->stored('o/i/oil-cooler_1.webp', 'COOLER');
        $upload = $this->upload('oil-cooler.webp', 'COOLER');

        $found = $this->finder()->find(['oil-cooler.webp' => $upload], ['0001' => ['additional_images' => '/a/b/x.webp,/o/i/oil-cooler_1.webp']]);

        self::assertSame(['oil-cooler.webp' => ['/o/i/oil-cooler_1.webp']], $found);
    }

    public function testAnUnderscoreGalleryPhotoStoredWithASuffixIsFound(): void
    {
        // "0001_2.jpg" stored as "0001_2_1.jpg": stripping the suffix gives "0001_2.jpg", not "0001.jpg".
        mkdir($this->root . '/media/catalog/product/0/0', 0777, true);
        $this->stored('0/0/0001_2_1.jpg', 'GALLERY');
        $upload = $this->upload('0001_2.jpg', 'GALLERY');

        $found = $this->finder()->find(['0001_2.jpg' => $upload], ['0001' => ['additional_images' => '/0/0/0001_2_1.jpg']]);

        self::assertSame(['0001_2.jpg' => ['/0/0/0001_2_1.jpg']], $found);
    }

    public function testAJpegUploadedAsPngIsFoundStoredAsJpg(): void
    {
        // PhotoStore keeps "9046_1.png" holding a JPEG as "9046_1.jpg"; uploading it again changes nothing.
        mkdir($this->root . '/media/catalog/product/9/0', 0777, true);
        $this->stored('9/0/9046_1.jpg', 'PUMP');
        $upload = $this->upload('9046_1.png', 'PUMP');

        $found = $this->finder()->find(['9046_1.png' => $upload], ['9046' => ['additional_images' => '/9/0/9046_1.jpg']]);

        self::assertSame(['9046_1.png' => ['/9/0/9046_1.jpg']], $found);
    }

    public function testADifferentImageUnderTheSameNameIsNotTheSame(): void
    {
        $this->stored('o/i/oil-cooler.webp', 'OLD COOLER');
        $this->stored('o/i/oil-pump.webp', 'NEW!!');
        $upload = $this->upload('oil-cooler.webp', 'NEW COOLER');

        // Same size, different bytes; and an identical file under ANOTHER name is not a candidate.
        $found = $this->finder()->find(
            ['oil-cooler.webp' => $upload],
            ['0001' => ['base_image' => '/o/i/oil-cooler.webp', 'small_image' => '/o/i/oil-pump.webp']]
        );

        self::assertSame([], $found);
    }

    public function testAStoredFileMissingFromDiskIsSimplyNotAMatch(): void
    {
        $upload = $this->upload('oil-cooler.webp', 'COOLER');

        self::assertSame([], $this->finder()->find(['oil-cooler.webp' => $upload], ['0001' => ['base_image' => '/o/i/oil-cooler.webp']]));
    }

    private function finder(): IdenticalPhotos
    {
        $media = new Read($this->createMock(ReadFactory::class), new File(), $this->root . '/media');
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($media);

        return new IdenticalPhotos($filesystem);
    }

    private function stored(string $relative, string $content): void
    {
        file_put_contents($this->root . '/media/catalog/product/' . $relative, $content);
    }

    private function upload(string $name, string $content): string
    {
        file_put_contents($this->root . '/batch/' . $name, $content);

        return $this->root . '/batch/' . $name;
    }
}
