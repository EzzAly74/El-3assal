<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Text;

use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Text\ArabicNumerals;

/**
 * @covers \Spartrak\DataTransfer\Model\Text\ArabicNumerals
 */
class ArabicNumeralsTest extends TestCase
{
    /**
     * @dataProvider numbers
     */
    public function testNumbersTypedOnAnArabicKeyboardBecomeParseable(string $typed, string $expected): void
    {
        self::assertSame($expected, (new ArabicNumerals())->toNumber($typed));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function numbers(): array
    {
        return [
            'arabic-indic with decimal' => ['١٢٥٠٫٥', '1250.5'],
            'arabic thousands separator' => ['١٬٢٥٠', '1250'],
            'persian digits' => ['۸۵۰', '850'],
            'latin thousands comma' => ['1,250.75', '1250.75'],
            'rtl mark around a number' => ["\u{200F}850\u{200F}", '850'],
            'negative' => ['-١٠', '-10'],
            'already latin' => ['850.5', '850.5'],
            'not a number stays as typed' => ['abc', 'abc'],
        ];
    }

    public function testDateDigitsAreConvertedAndSeparatorsKept(): void
    {
        self::assertSame('2026-10-07', (new ArabicNumerals())->toLatinDigits('٢٠٢٦-١٠-٠٧'));
    }
}
