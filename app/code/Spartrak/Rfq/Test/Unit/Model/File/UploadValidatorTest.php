<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model\File;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Driver\File\Mime;
use PHPUnit\Framework\TestCase;
use Spartrak\Rfq\Model\File\UploadValidator;

/**
 * The real sniffer and the real file driver against real bytes: an .xlsx is
 * a zip container, an .xls an OLE compound file, the quotation a PDF. A
 * file's name cannot talk its way past its content.
 *
 * Fixtures go under a project-relative directory (the real drivers reject
 * the Windows temp path on this machine).
 *
 * @covers \Spartrak\Rfq\Model\File\UploadValidator
 */
class UploadValidatorTest extends TestCase
{
    private const MB = 1048576;

    /** The OLE compound-file signature, then padding to one 512-byte sector. */
    private const OLE_HEADER = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    private string $directory;

    private UploadValidator $validator;

    protected function setUp(): void
    {
        $this->directory = 'var/spartrak-rfq-upload-test-' . bin2hex(random_bytes(4));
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

    public function testARealXlsxPasses(): void
    {
        $path = $this->xlsx('elnasr_parts_list.xlsx');

        $this->validator->arm(UploadValidator::KIND_REQUEST, 'XLSX', 5 * self::MB);
        $this->validator->validate($path);

        self::assertContains($this->validator->detectedMime(), UploadValidator::ALLOWED['request']['xlsx']);
    }

    public function testAnOleXlsPasses(): void
    {
        $path = $this->fixture('workshop_order.xls', str_pad(self::OLE_HEADER, 1536, "\0"));

        $this->validator->arm(UploadValidator::KIND_REQUEST, 'xls', 5 * self::MB);
        $this->validator->validate($path);

        self::assertContains($this->validator->detectedMime(), UploadValidator::ALLOWED['request']['xls']);
    }

    /**
     * Figma A2·e: «price_list.pdf» — «الملف ده مش Excel».
     */
    public function testAPdfIsRefusedByItsExtensionAlone(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The file must be Excel (xlsx or xls). Upload it again.');

        $this->validator->arm(UploadValidator::KIND_REQUEST, 'pdf', 5 * self::MB);
    }

    public function testAScriptRenamedToXlsxIsRefused(): void
    {
        $path = $this->fixture('parts.xlsx', "<?php echo 'x';\n");

        $this->validator->arm(UploadValidator::KIND_REQUEST, 'xlsx', 5 * self::MB);

        $this->expectException(LocalizedException::class);
        $this->validator->validate($path);
    }

    public function testAnEmptyFileIsRefused(): void
    {
        $path = $this->fixture('empty.xlsx', '');

        $this->validator->arm(UploadValidator::KIND_REQUEST, 'xlsx', 5 * self::MB);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The file is empty.');
        $this->validator->validate($path);
    }

    public function testAFileOverTheLimitIsRefused(): void
    {
        $path = $this->xlsx('big.xlsx');

        $this->validator->arm(UploadValidator::KIND_REQUEST, 'xlsx', 10);

        $this->expectException(LocalizedException::class);
        $this->validator->validate($path);
    }

    public function testTheQuotationMustBeAPdf(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The quotation must be a PDF file.');

        $this->validator->arm(UploadValidator::KIND_QUOTATION, 'xlsx', 10 * self::MB);
    }

    public function testARealPdfQuotationPasses(): void
    {
        $path = $this->fixture('Q-1045_quotation.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        $this->validator->arm(UploadValidator::KIND_QUOTATION, 'pdf', 10 * self::MB);
        $this->validator->validate($path);

        self::assertSame('application/pdf', $this->validator->detectedMime());
    }

    private function xlsx(string $name): string
    {
        $path = $this->directory . '/' . $name;
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook/>');
        $zip->close();

        return $path;
    }

    private function fixture(string $name, string $bytes): string
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, $bytes);

        return $path;
    }
}
