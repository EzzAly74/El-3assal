<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Photo;

use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Photo\PhotoRows;

/**
 * @covers \Spartrak\DataTransfer\Model\Photo\PhotoRows
 */
class PhotoRowsTest extends TestCase
{
    /** A product as it is stored: one picture in every role, one extra. */
    private const CURRENT = [
        'base_image' => '/o/l/old.jpg',
        'small_image' => '/o/l/old.jpg',
        'thumbnail_image' => '/o/l/old.jpg',
        'swatch_image' => '/o/l/old.jpg',
        'additional_images' => '/e/x/extra.jpg',
    ];

    /** The same product as an exported sheet row carries it. */
    private const EXPORTED = ['sku' => '0001'] + self::CURRENT;

    private const NO_PHOTOS = ['main' => [], 'gallery' => []];

    private PhotoRows $rows;

    protected function setUp(): void
    {
        $this->rows = new PhotoRows();
    }

    public function testPhotosAreMatchedByTheirSkuIgnoringCaseAndOrderedByNumber(): void
    {
        $match = $this->rows->match(
            ['0001-3.JPG', '0001.jpg', '0001-2.png', 'abc-1.webp', 'nobody.jpg'],
            ['0001' => '0001', 'abc-1' => 'ABC-1']
        );

        self::assertSame(['main' => ['0001.jpg'], 'gallery' => [2 => ['0001-2.png'], 3 => ['0001-3.JPG']]], $match['bySku']['0001']);
        // A SKU that itself ends in "-1" is that SKU's main photo, not SKU "abc"'s gallery.
        self::assertSame(['abc-1.webp'], $match['bySku']['ABC-1']['main']);
        self::assertSame(['nobody.jpg'], $match['unmatched']);
    }

    public function testAnUnderscoreNumbersAGalleryPhotoTooUnlessTheWholeNameIsASku(): void
    {
        $match = $this->rows->match(['0001_2.jpg', '0001_3.webp', 'abc_1.png'], ['0001' => '0001', 'abc_1' => 'abc_1', 'abc' => 'abc']);

        self::assertSame([2 => ['0001_2.jpg'], 3 => ['0001_3.webp']], $match['bySku']['0001']['gallery']);
        self::assertSame(['abc_1.png'], $match['bySku']['abc_1']['main']);
        self::assertArrayNotHasKey('abc', $match['bySku']);
    }

    public function testTwoPhotosWithTheSameNumberAreRefusedNotOneDropped(): void
    {
        $match = $this->rows->match(['0001-2.jpg', '0001_2.jpg'], ['0001' => '0001']);
        $result = $this->rows->applyToRow(['sku' => '0001'], $match['bySku']['0001'], $this->uploaded('0001-2.jpg', '0001_2.jpg'), []);

        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('0001-2.jpg, 0001_2.jpg', $result['errors'][0]);
    }

    public function testAPhotoTheSheetNamesIsNotUnmatchedWhateverItIsCalled(): void
    {
        // Found by running the test kit: piston-ring-100.png, named in SKU
        // 100's Main image cell, was reported as matching no product.
        $match = $this->rows->match(['piston-ring-100.png', 'stray.jpg'], ['100' => '100'], ['piston-ring-100.png' => true]);

        self::assertSame(['stray.jpg'], $match['unmatched']);
        self::assertSame([], $match['bySku']);
    }

    public function testAPhotoOnAProductWithNoImagesFillsAllFourRoles(): void
    {
        $result = $this->rows->applyToRow(['sku' => '0001'], ['main' => ['0001.jpg'], 'gallery' => []], $this->uploaded('0001.jpg'), []);

        foreach (PhotoRows::ROLES as $code) {
            self::assertSame('0001.jpg', $result['values'][$code], $code);
        }

        self::assertSame([], $result['errors']);
        self::assertSame([], $result['remove']);
    }

    public function testANewPhotoReplacesTheMainImageOfAnExportedRowAndTheOldOneGoes(): void
    {
        $result = $this->rows->applyToRow(self::EXPORTED, ['main' => ['0001.jpg'], 'gallery' => []], $this->uploaded('0001.jpg'), self::CURRENT);

        self::assertSame('0001.jpg', $result['values']['base_image']);
        self::assertSame('0001.jpg', $result['values']['swatch_image']);
        self::assertSame(['/o/l/old.jpg'], $result['remove']);
        self::assertSame([], $result['errors']);
    }

    public function testARoleWithItsOwnPictureKeepsItWhenTheMainImageChanges(): void
    {
        $current = ['thumbnail_image' => '/t/h/thumb.jpg'] + self::CURRENT;

        $result = $this->rows->applyToRow(['sku' => '0001'] + $current, ['main' => ['0001.jpg'], 'gallery' => []], $this->uploaded('0001.jpg'), $current);

        self::assertSame('/t/h/thumb.jpg', $result['values']['thumbnail_image']);
        self::assertSame('0001.jpg', $result['values']['small_image']);
        self::assertNotContains('/t/h/thumb.jpg', $result['remove']);
    }

    public function testASheetThatNamesAnotherMainPhotoConflictsWithAnUploadedSkuPhoto(): void
    {
        $result = $this->rows->applyToRow(
            ['base_image' => 'front.jpg'] + self::EXPORTED,
            ['main' => ['0001.jpg'], 'gallery' => []],
            $this->uploaded('0001.jpg', 'front.jpg'),
            self::CURRENT
        );

        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('front.jpg', $result['errors'][0]);
    }

    public function testTwoMainPhotosForOneProductAreAnError(): void
    {
        $result = $this->rows->applyToRow(['sku' => '0001'], ['main' => ['0001.jpg', '0001.png'], 'gallery' => []], $this->uploaded('0001.jpg', '0001.png'), []);

        self::assertCount(1, $result['errors']);
    }

    public function testACellMayOnlyNameAnUploadedPhotoOrOneOfTheProductsOwnImages(): void
    {
        $result = $this->rows->applyToRow(
            ['base_image' => 'missing.jpg', 'additional_images' => '/a/b/someone-elses.jpg'] + self::EXPORTED,
            self::NO_PHOTOS,
            [],
            self::CURRENT
        );

        self::assertCount(2, $result['errors']);
    }

    public function testAnUploadedNameIsMatchedWhateverItsCaseAndStoredAsUploaded(): void
    {
        $result = $this->rows->applyToRow(['sku' => '0001', 'base_image' => 'FRONT.JPG'], self::NO_PHOTOS, $this->uploaded('front.jpg'), []);

        self::assertSame('front.jpg', $result['values']['base_image']);
        self::assertSame([], $result['errors']);
    }

    public function testGalleryPhotosAreAddedToTheExtrasAndNothingIsRemoved(): void
    {
        $result = $this->rows->applyToRow(self::EXPORTED, ['main' => [], 'gallery' => [2 => ['0001-2.jpg']]], $this->uploaded('0001-2.jpg'), self::CURRENT);

        self::assertSame('/e/x/extra.jpg,0001-2.jpg', $result['values']['additional_images']);
        self::assertSame([], $result['remove']);
    }

    public function testAProductWithNoImageTakesItsFirstGalleryPhotoAsMainInEveryRole(): void
    {
        // The admin's case: only 9046_1.png and 9046_3.png were uploaded for a product with no photos.
        $result = $this->rows->applyToRow(
            ['sku' => '9046'],
            ['main' => [], 'gallery' => [1 => ['9046_1.png'], 3 => ['9046_3.png']]],
            $this->uploaded('9046_1.png', '9046_3.png'),
            []
        );

        foreach (PhotoRows::ROLES as $code) {
            self::assertSame('9046_1.png', $result['values'][$code], $code);
        }

        // Main, not also an extra.
        self::assertSame('9046_3.png', $result['values']['additional_images']);
        self::assertSame([], $result['errors']);
    }

    public function testAProductImportedWithPhotosButNoMainImageIsRepairedByUploadingThemAgain(): void
    {
        // Imported before this rule: one gallery image, no role.
        $current = ['additional_images' => '/9/0/9046_1.jpg'];

        $result = $this->rows->applyToRow(
            ['sku' => '9046'],
            ['main' => [], 'gallery' => [1 => ['9046_1.png']]],
            $this->uploaded('9046_1.png'),
            $current,
            ['9046_1.png' => ['/9/0/9046_1.jpg']]
        );

        foreach (PhotoRows::ROLES as $code) {
            self::assertSame('/9/0/9046_1.jpg', $result['values'][$code], $code);
        }

        self::assertSame('', $result['values']['additional_images']);
        self::assertSame([], $result['remove']);
    }

    public function testASheetGivingOnlyMoreImagesMakesTheFirstTheMainImage(): void
    {
        $result = $this->rows->applyToRow(['sku' => '0001', 'additional_images' => 'a.jpg,b.jpg'], self::NO_PHOTOS, $this->uploaded('a.jpg', 'b.jpg'), []);

        self::assertSame('a.jpg', $result['values']['base_image']);
        self::assertSame('a.jpg', $result['values']['thumbnail_image']);
        self::assertSame('b.jpg', $result['values']['additional_images']);
    }

    public function testAProductThatHasAMainImageKeepsItWhenOnlyGalleryPhotosAreUploaded(): void
    {
        $result = $this->rows->applyToRow(['sku' => '0001'], ['main' => [], 'gallery' => [2 => ['0001_2.jpg']]], $this->uploaded('0001_2.jpg'), self::CURRENT);

        self::assertSame('', $result['values']['base_image'] ?? '');
        self::assertSame('0001_2.jpg', $result['values']['additional_images']);
        // The main image and the existing extra both stay.
        self::assertSame([], $result['remove']);
    }

    public function testDeletingAPathFromMoreImagesRemovesThatImage(): void
    {
        $current = ['additional_images' => '/e/x/extra.jpg,/e/x/extra2.jpg'] + self::CURRENT;

        $result = $this->rows->applyToRow(['sku' => '0001', 'additional_images' => '/e/x/extra2.jpg'], self::NO_PHOTOS, [], $current);

        self::assertSame(['/e/x/extra.jpg'], $result['remove']);
    }

    public function testClearingMoreImagesRemovesEveryExtraButNoRoleImage(): void
    {
        $result = $this->rows->applyToRow(['sku' => '0001', 'additional_images' => '__EMPTY__VALUE__'], self::NO_PHOTOS, [], self::CURRENT);

        self::assertSame(['/e/x/extra.jpg'], $result['remove']);
        // The marker is not a file name; it never reaches Magento's import.
        self::assertSame('', $result['values']['additional_images']);
    }

    public function testTheExportsPhotoNamesReadBackAsTheProductsOwnPhotos(): void
    {
        // As the export writes it: names, roles that equal the main image left empty.
        $exported = ['sku' => '0001', 'base_image' => 'old.jpg', 'additional_images' => 'extra.jpg'];

        $result = $this->rows->applyToRow($exported, self::NO_PHOTOS, [], self::CURRENT);

        self::assertSame('/o/l/old.jpg', $result['values']['base_image']);
        self::assertSame('/e/x/extra.jpg', $result['values']['additional_images']);
        self::assertSame([], $result['remove']);
        self::assertSame([], $result['errors']);
    }

    public function testAPhotoUploadedUnderTheSameNameReplacesTheStoredOne(): void
    {
        $result = $this->rows->applyToRow(
            ['sku' => '0001', 'base_image' => 'old.jpg'],
            self::NO_PHOTOS,
            $this->uploaded('old.jpg'),
            self::CURRENT
        );

        self::assertSame('old.jpg', $result['values']['base_image']);
        self::assertSame('old.jpg', $result['values']['small_image']);
        self::assertSame(['/o/l/old.jpg'], $result['remove']);
    }

    /**
     * Re-uploading the photos a product already has — through a sheet cell,
     * a SKU-named file or a gallery file — changes nothing.
     */
    public function testReUploadingTheSamePhotosChangesNothing(): void
    {
        $identical = ['old.jpg' => ['/o/l/old.jpg'], '0001.jpg' => ['/o/l/old.jpg'], '0001-2.jpg' => ['/e/x/extra.jpg']];
        $uploaded = $this->uploaded('old.jpg', '0001.jpg', '0001-2.jpg');

        $bySheet = $this->rows->applyToRow(['sku' => '0001', 'base_image' => 'old.jpg'], self::NO_PHOTOS, $uploaded, self::CURRENT, $identical);
        $bySku = $this->rows->applyToRow(['sku' => '0001'], ['main' => ['0001.jpg'], 'gallery' => [2 => ['0001-2.jpg']]], $uploaded, self::CURRENT, $identical);

        foreach ([$bySheet, $bySku] as $result) {
            self::assertSame('/o/l/old.jpg', $result['values']['base_image']);
            self::assertSame([], $result['remove']);
            self::assertSame([], $result['errors']);
            // No role is pointed at a new upload.
            foreach (PhotoRows::ROLES as $code) {
                self::assertNotSame('0001.jpg', $result['values'][$code] ?? '');
            }
        }

        self::assertSame('/e/x/extra.jpg', $bySku['values']['additional_images']);
    }

    public function testAPhotoIdenticalToAnotherProductsPhotoIsStillNewForThisOne(): void
    {
        // Same picture as /x/y/other.jpg — but this product does not have that image.
        $result = $this->rows->applyToRow(['sku' => '0001'], ['main' => ['0001.jpg'], 'gallery' => []], $this->uploaded('0001.jpg'), self::CURRENT, ['0001.jpg' => ['/x/y/other.jpg']]);

        self::assertSame('0001.jpg', $result['values']['base_image']);
    }

    public function testARowThatTouchesNoImageChangesNothing(): void
    {
        $result = $this->rows->applyToRow(self::EXPORTED, self::NO_PHOTOS, [], self::CURRENT);

        self::assertSame(self::EXPORTED['base_image'], $result['values']['base_image']);
        self::assertSame([], $result['remove']);
        self::assertSame([], $result['errors']);
    }

    /**
     * @return array<string, string>
     */
    private function uploaded(string ...$names): array
    {
        $map = [];

        foreach ($names as $name) {
            $map[mb_strtolower($name)] = $name;
        }

        return $map;
    }
}
