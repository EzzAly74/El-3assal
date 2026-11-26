<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validator\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spartrak\OrderNotification\Model\RecipientAddress;

/**
 * Against Magento's REAL EmailAddress validator, not a mock: the point of the
 * class is what that validator accepts.
 *
 * @covers \Spartrak\OrderNotification\Model\RecipientAddress
 */
class RecipientAddressTest extends TestCase
{
    private RecipientAddress $address;

    protected function setUp(): void
    {
        $this->address = new RecipientAddress(new EmailAddress());
    }

    public function testAValidAddressIsReturnedTrimmed(): void
    {
        self::assertSame('orders@elassal.com.eg', $this->address->normalise("  orders@elassal.com.eg \t"));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalid(): array
    {
        return [
            'empty' => [''],
            'no at' => ['orders.example.com'],
            'no domain' => ['orders@'],
            'no tld' => ['orders@company'],
            'bogus tld' => ['orders@company.c0m'],
            'two addresses' => ['a@example.com,b@example.com'],
            'semicolon' => ['a@example.com;b@example.com'],
            'header injection' => ["a@example.com\r\nBcc: x@evil.test"],
            'space inside' => ['a b@example.com'],
            'too long' => [str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 63) . '.com'],
        ];
    }

    #[DataProvider('invalid')]
    public function testAnythingButOneValidAddressIsRefused(string $value): void
    {
        $this->expectException(LocalizedException::class);
        $this->address->normalise($value);
    }
}
