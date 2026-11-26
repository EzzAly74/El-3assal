<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Math\Random;

/**
 * The secrets of one sign-in attempt, held in the shopper's session between
 * the redirect to Google and the callback: `state`, the PKCE verifier, the
 * nonce and where to send them afterwards.
 *
 * Single use and short lived: claim() removes it whatever the outcome, and an
 * attempt older than TTL is refused.
 */
class OAuthState
{
    private const SESSION_KEY = 'spartrak_social_oauth';
    private const TTL_SECONDS = 600;

    public function __construct(
        private readonly CustomerSession $session,
        private readonly Random $random
    ) {
    }

    /**
     * @return array{state: string, verifier: string, challenge: string, nonce: string}
     */
    public function begin(string $provider, string $returnUrl): array
    {
        $state = $this->random->getRandomString(43);
        $verifier = $this->random->getRandomString(64);
        $nonce = $this->random->getRandomString(32);

        $this->session->setData(self::SESSION_KEY, [
            'provider' => $provider,
            'state' => $state,
            'verifier' => $verifier,
            'nonce' => $nonce,
            'return_url' => $returnUrl,
            'started_at' => time(),
        ]);

        return [
            'state' => $state,
            'verifier' => $verifier,
            'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'nonce' => $nonce,
        ];
    }

    /**
     * The stored attempt if `$state` matches it, else null. Removed either way.
     *
     * @return array{verifier: string, nonce: string, return_url: string}|null
     */
    public function claim(string $provider, string $state): ?array
    {
        $stored = $this->session->getData(self::SESSION_KEY, true);

        if (!is_array($stored)
            || ($stored['provider'] ?? null) !== $provider
            || !is_string($stored['state'] ?? null)
            || $state === ''
            || !hash_equals($stored['state'], $state)
            || (int) ($stored['started_at'] ?? 0) < time() - self::TTL_SECONDS
        ) {
            return null;
        }

        return [
            'verifier' => (string) $stored['verifier'],
            'nonce' => (string) $stored['nonce'],
            'return_url' => (string) $stored['return_url'],
        ];
    }

    /**
     * Where an attempt that failed should land, without consuming anything.
     */
    public function peekReturnUrl(): ?string
    {
        $stored = $this->session->getData(self::SESSION_KEY);

        return is_array($stored) && is_string($stored['return_url'] ?? null) ? $stored['return_url'] : null;
    }
}
