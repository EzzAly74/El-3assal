<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\BrandModel;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;
use Spartrak\Catalog\Model\ResourceModel\AttributeOptionLabels;

/**
 * @covers \Spartrak\Catalog\Model\BrandModel\OptionLabels
 */
class OptionLabelsTest extends TestCase
{
    private OptionLabels $labels;

    protected function setUp(): void
    {
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getId')->willReturn(42);

        $eavConfig = $this->createMock(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturn($attribute);

        $resource = $this->createMock(AttributeOptionLabels::class);
        $resource->method('load')->with(42)->willReturn([
            // Option id 80 is a DIFFERENT model than the one called "80".
            ['id' => 80, 'admin' => '1104', 'labels' => []],
            ['id' => 501, 'admin' => '80', 'labels' => []],
            ['id' => 502, 'admin' => '6C', 'labels' => ['٦ سي']],
            ['id' => 503, 'admin' => 'TS', 'labels' => []],
            ['id' => 504, 'admin' => 'ts', 'labels' => []],
            ['id' => 505, 'admin' => '4.236', 'labels' => []],
        ]);

        $this->labels = new OptionLabels($eavConfig, $resource);
    }

    public function testALabelIsMatchedAsALabelNeverAsAnOptionId(): void
    {
        self::assertSame(501, $this->labels->find('model', '80'));
    }

    public function testCaseAndSpacingAreIgnored(): void
    {
        self::assertSame(502, $this->labels->find('model', '  6c '));
    }

    public function testAStoreLabelResolvesWhenNoAdminLabelMatches(): void
    {
        self::assertSame(502, $this->labels->find('model', '6  سي'));
    }

    public function testArabicIndicDigitsAreNormalised(): void
    {
        self::assertSame(505, $this->labels->find('model', '٤٫٢٣٦'));
    }

    public function testTwoOptionsWithOneLabelAreAmbiguousNotAGuess(): void
    {
        self::assertNull($this->labels->find('model', 'TS'));
        self::assertTrue($this->labels->isAmbiguous('model', 'TS'));
    }

    public function testAnUnknownLabelIsNullAndNotAmbiguous(): void
    {
        self::assertNull($this->labels->find('model', '999'));
        self::assertFalse($this->labels->isAmbiguous('model', '999'));
    }
}
