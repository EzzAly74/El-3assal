<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\Product\Attribute\Backend;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Model\Product\Attribute\Backend\ItemCode;

/**
 * @covers \Spartrak\Catalog\Model\Product\Attribute\Backend\ItemCode
 */
class ItemCodeTest extends TestCase
{
    private function backend(): ItemCode
    {
        // A shared code is allowed: the save must never ask whether another
        // product already carries it.
        $resource = $this->createMock(ProductResource::class);
        $resource->expects(self::never())->method('checkAttributeUniqueValue');

        $attribute = $this->createMock(Attribute::class);
        $attribute->method('getAttributeCode')->willReturn('item_code');
        $attribute->method('getEntity')->willReturn($resource);

        $backend = new ItemCode();
        $backend->setAttribute($attribute);

        return $backend;
    }

    public function testACodeIsSavedTrimmedWithoutAUniquenessCheck(): void
    {
        $product = new DataObject(['item_code' => '  SFT-13990 ']);

        $this->backend()->beforeSave($product);

        self::assertSame('SFT-13990', $product->getData('item_code'));
    }

    public function testABlankCodeIsStoredAsNull(): void
    {
        $product = new DataObject(['item_code' => '   ']);

        $this->backend()->beforeSave($product);

        self::assertNull($product->getData('item_code'));
    }

    public function testASaveThatDoesNotCarryTheCodeIsLeftAlone(): void
    {
        $product = new DataObject(['price' => 10]);

        $this->backend()->beforeSave($product);

        self::assertFalse($product->hasData('item_code'));
    }
}
