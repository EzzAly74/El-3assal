<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\InstaPay\Test\Unit\Model;

use Magento\Framework\Filesystem;
use Magento\Framework\Math\Random;
use PHPUnit\Framework\TestCase;
use Spartrak\InstaPay\Model\ProofStorage;

/**
 * @covers \Spartrak\InstaPay\Model\ProofStorage
 */
class ProofStorageTest extends TestCase
{
    private ProofStorage $storage;

    protected function setUp(): void
    {
        $this->storage = new ProofStorage(
            $this->createMock(Filesystem::class),
            $this->createMock(Random::class)
        );
    }

    public function testPngIsAnAcceptedFormat(): void
    {
        self::assertContains('png', $this->storage->getAllowedExtensions());
    }

    /**
     * The type is decided from the bytes — a real 1x1 PNG, named `.jpg` to
     * prove the name is ignored. store() itself needs is_uploaded_file(), so
     * the private resolver is called directly.
     */
    public function testAPngIsRecognisedFromItsBytes(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'proof');
        file_put_contents($path, (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));

        try {
            $resolve = new \ReflectionMethod(ProofStorage::class, 'resolveExtension');
            $resolve->setAccessible(true);

            self::assertSame('png', $resolve->invoke($this->storage, ['tmp_name' => $path, 'name' => 'receipt.jpg']));
        } finally {
            unlink($path);
        }
    }

    /**
     * @dataProvider storedPaths
     */
    public function testStoredProofIsServedWithTheTypeOfItsVerifiedExtension(string $path, string $type): void
    {
        self::assertSame($type, $this->storage->getMimeType($path));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function storedPaths(): array
    {
        return [
            'png'     => ['/var/spartrak/instapay/ab/cd/abcd.png', 'image/png'],
            'jpg'     => ['ab/cd/abcd.jpg', 'image/jpeg'],
            'heic'    => ['ab/cd/abcd.HEIC', 'image/heic'],
            'unknown' => ['ab/cd/abcd.php', 'application/octet-stream'],
        ];
    }
}
