<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Document;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Driver\File\Mime;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Document\UploadValidator;

/**
 * The upload check reads real bytes: the real Mime sniffer and the real file
 * driver, against fixture files written by the test. Nothing is mocked —
 * the point is that a file's NAME cannot talk its way past its content.
 *
 * Fixtures go under a project-relative directory: the real filesystem
 * drivers on this machine reject the Windows temp path (see the project
 * memory on Gd2 and Windows paths).
 *
 * @covers \Spartrak\B2b\Model\Document\UploadValidator
 */
class UploadValidatorTest extends TestCase
{
    /** A 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private string $directory;

    private UploadValidator $validator;

    protected function setUp(): void
    {
        $this->directory = 'var/spartrak-b2b-upload-test-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0777, true);
        $this->validator = new UploadValidator(new Mime(), new FileDriver());
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testARealPngWithItsOwnExtensionPasses(): void
    {
        $path = $this->fixture('scan.png', base64_decode(self::PNG));

        $this->validator->prepare('png', 5 * 1048576);
        $this->validator->validate($path);

        self::assertSame('image/png', $this->validator->detectedMime());
    }

    public function testAScriptRenamedToPdfIsRefused(): void
    {
        $path = $this->fixture('tax_card.pdf', "<?php echo 'x';\n");

        $this->validator->prepare('pdf', 5 * 1048576);

        $this->expectException(LocalizedException::class);
        $this->validator->validate($path);
    }

    /**
     * A genuine image under the wrong extension is refused too: the admin
     * must receive exactly the kind of file the name claims.
     */
    public function testARealPngNamedPdfIsRefused(): void
    {
        $path = $this->fixture('register.pdf', base64_decode(self::PNG));

        $this->validator->prepare('pdf', 5 * 1048576);

        $this->expectException(LocalizedException::class);
        $this->validator->validate($path);
    }

    public function testAFileOverTheLimitIsRefused(): void
    {
        $path = $this->fixture('big.png', base64_decode(self::PNG) . str_repeat("\0", 2048));

        $this->validator->prepare('png', 1024);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The file is larger than');
        $this->validator->validate($path);
    }

    public function testADisallowedExtensionIsRefused(): void
    {
        $path = $this->fixture('scan.gif', base64_decode(self::PNG));

        $this->validator->prepare('gif', 5 * 1048576);

        $this->expectException(LocalizedException::class);
        $this->validator->validate($path);
    }

    private function fixture(string $name, string $contents): string
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, $contents);

        return $path;
    }
}
