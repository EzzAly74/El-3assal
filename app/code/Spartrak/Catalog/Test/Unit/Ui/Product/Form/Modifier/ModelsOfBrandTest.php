<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Ui\Product\Form\Modifier;

use Magento\Framework\Stdlib\ArrayManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Ui\Product\Form\Modifier\ModelsOfBrand;

/**
 * The REAL ArrayManager, not a mock: half of what this class does is finding
 * the Model field inside the shape Magento's own Eav modifier builds, and a
 * mocked path-finder would only prove that the test agrees with itself.
 *
 * @covers \Spartrak\Catalog\Ui\Product\Form\Modifier\ModelsOfBrand
 */
class ModelsOfBrandTest extends TestCase
{
    private const FIAT = 1;

    private const ZETOR = 3;

    private const M80 = 80;

    private const M1104 = 1104;

    private BrandModelLinksInterface&MockObject $links;

    private ModelsOfBrand $modifier;

    protected function setUp(): void
    {
        $this->links = $this->createMock(BrandModelLinksInterface::class);
        $this->modifier = new ModelsOfBrand(new ArrayManager(), $this->links);
    }

    public function testTheModelFieldGetsTheComponentAndTheRelation(): void
    {
        // "80" is Fiat's and Zetor's; "1104" is Zetor's alone.
        $this->links->method('getAll')->willReturn([
            self::FIAT => [self::M80],
            self::ZETOR => [self::M80, self::M1104],
        ]);

        $config = $this->modelConfig($this->modifier->modifyMeta($this->meta()));

        self::assertSame('Spartrak_Catalog/js/product/models-of-brand', $config['component']);
        self::assertSame(
            ['1' => ['80'], '3' => ['80', '1104']],
            $config['brandLinks'],
            'ids travel as strings, because an option value is a string and 80 !== "80" in JavaScript'
        );
    }

    /**
     * Only a model that belongs to SOME brand is constrained; the rest stay on
     * offer under every brand, which is what lets the relation be loaded
     * gradually.
     */
    public function testOnlyLinkedModelsAreListedAsConstrained(): void
    {
        $this->links->method('getAll')->willReturn([
            self::FIAT => [self::M80],
            self::ZETOR => [self::M80, self::M1104],
        ]);

        $constrained = $this->modelConfig($this->modifier->modifyMeta($this->meta()))['constrainedModels'];

        // Compared as a set: the order is the relation's own and means nothing
        // to the component, which indexes it.
        sort($constrained, SORT_STRING);

        self::assertSame(['1104', '80'], $constrained, 'each one once, however many brands link it');
    }

    public function testTheStockPickerIsLeftAloneWhenNothingIsLinkedYet(): void
    {
        $this->links->method('getAll')->willReturn([]);

        $config = $this->modelConfig($this->modifier->modifyMeta($this->meta()));

        self::assertArrayNotHasKey('component', $config);
    }

    public function testAFormWithoutAModelFieldIsUntouched(): void
    {
        $this->links->expects(self::never())->method('getAll');

        $meta = ['product-details' => ['children' => ['container_brand' => ['children' => ['brand' => []]]]]];

        self::assertSame($meta, $this->modifier->modifyMeta($meta));
    }

    /**
     * Model without Brand on the same form: there is nothing to filter BY, and
     * a picker filtering against a field the admin cannot see would empty
     * itself.
     */
    public function testAFormWithoutABrandFieldIsUntouched(): void
    {
        $this->links->expects(self::never())->method('getAll');

        $meta = ['product-details' => ['children' => ['container_model' => ['children' => ['model' => []]]]]];

        self::assertSame($meta, $this->modifier->modifyMeta($meta));
    }

    public function testDataIsNotTouched(): void
    {
        $data = ['product' => ['sku' => '7559']];

        self::assertSame($data, $this->modifier->modifyData($data));
    }

    /**
     * The shape Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\Eav
     * builds: a group, a `container_<code>` per attribute, the field inside it.
     *
     * @return array<string, mixed>
     */
    private function meta(): array
    {
        return [
            'product-details' => [
                'children' => [
                    'container_brand' => [
                        'children' => [
                            'brand' => ['arguments' => ['data' => ['config' => ['dataScope' => 'brand']]]],
                        ],
                    ],
                    'container_model' => [
                        'children' => [
                            'model' => ['arguments' => ['data' => ['config' => ['dataScope' => 'model']]]],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function modelConfig(array $meta): array
    {
        return $meta['product-details']['children']['container_model']['children']['model']
            ['arguments']['data']['config'];
    }
}
