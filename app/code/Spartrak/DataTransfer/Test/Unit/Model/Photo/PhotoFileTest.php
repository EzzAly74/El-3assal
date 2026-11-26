<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Photo;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Image\AdapterFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Spartrak\DataTransfer\Model\Photo\PhotoFile;
use Spartrak\DataTransfer\Model\Photo\PhotoRules;
use Spartrak\MediaWebp\Image\Adapter\Gd2;

/**
 * Real files through the real GD adapter (Spartrak_MediaWebp's, the one the
 * store runs), so "it decodes" and "it was scaled" are facts, not mocks.
 *
 * @covers \Spartrak\DataTransfer\Model\Photo\PhotoFile
 */
class PhotoFileTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        // Relative, not sys_get_temp_dir(): Gd2::open() refuses a path that
        // parses as a URL scheme, which a Windows drive ("C:\…") does. On the
        // Linux server the absolute batch path never has one.
        $this->dir = 'spartrak-photo-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testAnOrdinaryPhotoIsAcceptedAsItIs(): void
    {
        $path = $this->image('0001.jpg', 800, 800, 'imagejpeg');

        $result = $this->photoFile([1920, 1200], 650)->check($path, '0001.jpg');

        self::assertSame(['width' => 800, 'height' => 800, 'warnings' => []], $result);
    }

    public function testAPhotoLargerThanTheStoreKeepsIsScaledDownInProportion(): void
    {
        $path = $this->image('0001.png', 3000, 1500, 'imagepng');

        $result = $this->photoFile([1920, 1200], 650)->check($path, '0001.png');

        self::assertSame(1920, $result['width']);
        self::assertSame(960, $result['height']);
        self::assertSame([1920, 960], array_slice(getimagesize($path) ?: [], 0, 2));
        self::assertCount(1, $result['warnings']);
    }

    public function testWithResizeTurnedOffTheStoreKeepsThePhotoAsItIs(): void
    {
        $path = $this->image('0001.png', 3000, 1500, 'imagepng');

        $result = $this->photoFile(null, 650)->check($path, '0001.png');

        self::assertSame(3000, $result['width']);
    }

    public function testASmallPhotoIsAcceptedButFlagged(): void
    {
        $path = $this->image('0001.jpg', 300, 300, 'imagejpeg');

        $result = $this->photoFile([1920, 1200], 650)->check($path, '0001.jpg');

        self::assertCount(1, $result['warnings']);
        self::assertStringContainsString('650', $result['warnings'][0]);
    }

    public function testWebpIsAccepted(): void
    {
        $path = $this->image('0001.webp', 700, 700, 'imagewebp');

        self::assertSame(700, $this->photoFile([1920, 1200], 650)->check($path, '0001.webp')['width']);
    }

    /**
     * @dataProvider refusedNames
     */
    public function testUnsafeOrUnusableNamesAreRefused(string $name): void
    {
        $this->expectException(LocalizedException::class);

        $this->photoFile([1920, 1200], 650)->assertName($name);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedNames(): array
    {
        return [
            'a folder' => ['../0001.jpg'],
            'a Windows folder' => ['..\\0001.jpg'],
            'a script' => ['0001.php'],
            'a double extension' => ['0001.php.jpg.phtml'],
            'arabic' => ['بستم.jpg'],
            'a space' => ['0001 (2).jpg'],
            'a hidden file' => ['.htaccess'],
            'gif' => ['0001.gif'],
            'nothing' => [''],
        ];
    }

    public function testAJpegSavedAsPngIsAcceptedAndSaidToBeStoredAsJpg(): void
    {
        // As an admin uploaded it: 9046_1.png, a JPEG inside.
        $path = $this->image('9046_1.png', 800, 800, 'imagejpeg');

        $result = $this->photoFile([1920, 1200], 650)->check($path, '9046_1.png');

        self::assertSame(800, $result['width']);
        self::assertSame(['It is a JPG image, not PNG: it will be stored as 9046_1.jpg.'], $result['warnings']);
    }

    public function testAGifRenamedPngIsRefused(): void
    {
        $path = $this->image('0001.png', 100, 100, 'imagegif');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('is not a JPG, PNG or WebP image');

        $this->photoFile([1920, 1200], 650)->check($path, '0001.png');
    }

    public function testAScriptRenamedJpgIsRefused(): void
    {
        $path = $this->dir . '/0001.jpg';
        file_put_contents($path, '<?php echo "hello"; ?>');

        $this->expectException(LocalizedException::class);

        $this->photoFile([1920, 1200], 650)->check($path, '0001.jpg');
    }

    public function testAPhotoClaimingMorePixelsThanMemoryAllowsIsRefusedBeforeDecoding(): void
    {
        // A valid PNG header claiming 60000 × 60000 pixels, and no pixel data:
        // decoding it would need gigabytes, reading its header needs none.
        $path = $this->dir . '/0001.png';
        $ihdr = 'IHDR' . pack('NNCCCCC', 60000, 60000, 8, 2, 0, 0, 0);
        file_put_contents($path, "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('too large to process');

        $this->photoFile([1920, 1200], 650)->check($path, '0001.png');
    }

    /**
     * @param array{0: int, 1: int}|null $largestKept
     */
    private function photoFile(?array $largestKept, int $smallestSharp): PhotoFile
    {
        $rules = $this->getMockBuilder(PhotoRules::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['largestKept', 'smallestSharp'])
            ->getMock();
        $rules->method('largestKept')->willReturn($largestKept);
        $rules->method('smallestSharp')->willReturn($smallestSharp);

        $directory = $this->createMock(WriteInterface::class);
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);

        $factory = $this->createMock(AdapterFactory::class);
        $factory->method('create')->willReturnCallback(static fn () => new Gd2($filesystem, new NullLogger()));

        return new PhotoFile($rules, $factory, new NullLogger());
    }

    private function image(string $name, int $width, int $height, string $writer): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));
        $path = $this->dir . '/' . $name;
        $writer($image, $path);
        imagedestroy($image);

        return $path;
    }
}
