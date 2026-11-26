<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Test\Unit\Model;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Math\Random;
use PHPUnit\Framework\TestCase;
use Spartrak\SocialLogin\Model\OAuthState;

/**
 * @covers \Spartrak\SocialLogin\Model\OAuthState
 */
class OAuthStateTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $storage = [];

    private OAuthState $state;

    protected function setUp(): void
    {
        $session = $this->getMockBuilder(CustomerSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getData'])
            ->addMethods(['setData'])
            ->getMock();
        $session->method('setData')->willReturnCallback(function (string $key, mixed $value) use ($session) {
            $this->storage[$key] = $value;

            return $session;
        });
        $session->method('getData')->willReturnCallback(function (string $key = '', bool $clear = false): mixed {
            $value = $this->storage[$key] ?? null;

            if ($clear) {
                unset($this->storage[$key]);
            }

            return $value;
        });

        $this->state = new OAuthState($session, new Random());
    }

    public function testChallengeIsS256OfVerifier(): void
    {
        $attempt = $this->state->begin('google', 'https://store/ar/');

        self::assertSame(
            rtrim(strtr(base64_encode(hash('sha256', $attempt['verifier'], true)), '+/', '-_'), '='),
            $attempt['challenge']
        );
        self::assertGreaterThanOrEqual(43, strlen($attempt['verifier']));
    }

    public function testMatchingStateIsClaimedOnce(): void
    {
        $attempt = $this->state->begin('google', 'https://store/ar/cart');

        $claimed = $this->state->claim('google', $attempt['state']);

        self::assertSame('https://store/ar/cart', $claimed['return_url'] ?? null);
        self::assertSame($attempt['nonce'], $claimed['nonce'] ?? null);
        self::assertNull($this->state->claim('google', $attempt['state']), 'a state is single use');
    }

    public function testForgedStateIsRefusedAndBurnsTheAttempt(): void
    {
        $attempt = $this->state->begin('google', 'https://store/ar/');

        self::assertNull($this->state->claim('google', 'forged'));
        self::assertNull($this->state->claim('google', $attempt['state']));
    }

    public function testEmptyStateIsRefused(): void
    {
        $this->state->begin('google', 'https://store/ar/');

        self::assertNull($this->state->claim('google', ''));
    }
}
