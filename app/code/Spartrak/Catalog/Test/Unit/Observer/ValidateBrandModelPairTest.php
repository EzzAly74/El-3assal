<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Observer;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;
use Spartrak\Catalog\Observer\ValidateBrandModelPair;

/**
 * @covers \Spartrak\Catalog\Observer\ValidateBrandModelPair
 */
class ValidateBrandModelPairTest extends TestCase
{
    private const FIAT = 1;

    private const PERKINS = 2;

    private const M80 = 51;

    private const M1104 = 50;

    private BrandModelLinksInterface&MockObject $links;

    private ValidateBrandModelPair $observer;

    protected function setUp(): void
    {
        $brandsByModel = [self::M80 => [self::FIAT], self::M1104 => [self::PERKINS]];

        $this->links = $this->createMock(BrandModelLinksInterface::class);
        $this->links->method('getBrandIds')
            ->willReturnCallback(static fn (int $model): array => $brandsByModel[$model] ?? []);
        $this->links->method('rejectedModels')->willReturnCallback(
            static fn (array $chosen, array $models): array => array_values(array_filter(
                $models,
                static function (int $model) use ($chosen, $brandsByModel): bool {
                    $brands = $brandsByModel[$model] ?? [];

                    // Rejected only when the model is linked and NONE of the
                    // product's brands is among its own.
                    return $brands !== [] && array_intersect($chosen, $brands) === [];
                }
            ))
        );

        $labels = $this->createMock(OptionLabels::class);
        $labels->method('adminLabels')->willReturnMap([
            ['brand', [self::FIAT => 'فيات', self::PERKINS => 'بركنز']],
            ['model', [self::M80 => '80', self::M1104 => '1104']],
        ]);

        $this->observer = new ValidateBrandModelPair($this->links, $labels);
    }

    public function testANewProductWhoseModelsAllBelongToItsBrandIsSaved(): void
    {
        $this->observer->execute($this->event($this->product(null, [(string) self::FIAT], ['51'])));

        $this->addToAssertionCount(1);
    }

    /**
     * The business case: one part, several models, all of the brand's own.
     */
    public function testSeveralModelsOfTheSameBrandAreAccepted(): void
    {
        $this->observer->execute($this->event($this->product(null, [(string) self::PERKINS], ['50'])));

        $this->addToAssertionCount(1);
    }

    /**
     * The business case for a multi-brand product: a part that fits a Fiat
     * machine and a Perkins engine. Each model belongs to one of the two, and
     * the rule is AT LEAST ONE — so the pair is legal.
     */
    public function testAModelIsAcceptedWhenANY_OfTheProductsBrandsOwnsIt(): void
    {
        $this->observer->execute($this->event(
            $this->product(null, [(string) self::FIAT, (string) self::PERKINS], ['51', '50'])
        ));

        $this->addToAssertionCount(1);
    }

    public function testAModelNoneOfTheBrandsOwnsIsStillRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/1104/');

        // Fiat owns 80; nobody here owns 1104.
        $this->observer->execute($this->event(
            $this->product(null, [(string) self::FIAT], ['51', '50'])
        ));
    }

    /**
     * Adding a brand is an edit to the pair and must be re-checked, exactly
     * as adding a model is.
     */
    public function testAddingABrandToAnExistingProductIsAChange(): void
    {
        $this->links->expects(self::once())->method('rejectedModels')->willReturn([]);

        $product = $this->product(
            7,
            [(string) self::FIAT, (string) self::PERKINS],
            ['51'],
            (string) self::FIAT,
            '51'
        );

        $this->observer->execute($this->event($product));
    }

    public function testAModelFromAnotherBrandIsRefusedAndNamed(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/1104/');

        $this->observer->execute($this->event($this->product(null, [(string) self::FIAT], ['51', '50'])));
    }

    /**
     * A model nobody has linked yet is unconstrained — the relation can be
     * filled in gradually without breaking saves.
     */
    public function testAnUnlinkedModelIsAccepted(): void
    {
        $this->observer->execute($this->event($this->product(null, [(string) self::FIAT], ['999'])));

        $this->addToAssertionCount(1);
    }

    /**
     * The defect `dataHasChangedFor()` would cause: the stored value is the
     * string "51", the form posts ['51'], and core would call that a change —
     * applying the rule to every product update, and reporting an old
     * mismatch on a pair nobody touched.
     */
    public function testReorderingNothingOnAnExistingProductIsNotAChange(): void
    {
        $this->links->expects(self::never())->method('rejectedModels');

        $product = $this->product(7, [(string) self::FIAT], ['51'], (string) self::FIAT, '51');
        $product->method('dataHasChangedFor')->willReturn(false);

        $this->observer->execute($this->event($product));
    }

    public function testAnExistingProductWhoseModelListChangesIsChecked(): void
    {
        $this->expectException(LocalizedException::class);

        $product = $this->product(7, [(string) self::FIAT], ['51', '50'], (string) self::FIAT, '51');
        $product->method('dataHasChangedFor')->willReturn(false);

        $this->observer->execute($this->event($product));
    }

    public function testSomethingThatIsNotAProductIsIgnored(): void
    {
        $this->links->expects(self::never())->method('rejectedModels');

        $this->observer->execute(new Observer(['event' => new Event(['product' => new DataObject()])]));
    }

    /**
     * @param string[] $brandIds as the admin form posts them — brand is a
     *                 multiselect too since AllowManyBrandsPerProduct
     * @param string[] $modelIds as the admin form posts them
     */
    private function product(
        ?int $id,
        array $brandIds,
        array $modelIds,
        ?string $storedBrands = null,
        ?string $storedModels = null
    ): Product&MockObject {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getData')->willReturnMap([
            ['brand', null, $brandIds],
            ['model', null, $modelIds],
        ]);
        $product->method('getOrigData')->willReturnMap([
            ['brand', $storedBrands],
            ['model', $storedModels],
        ]);

        return $product;
    }

    private function event(object $product): Observer
    {
        return new Observer(['event' => new Event(['product' => $product])]);
    }
}
