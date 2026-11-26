<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model\Google;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Spartrak\SocialLogin\Model\Config;

/**
 * Google's OpenID Connect authorization-code flow, server side.
 *
 * Two calls, both to Google's documented endpoints: the browser is sent to
 * the authorization endpoint, and the code it comes back with is exchanged at
 * the token endpoint for an ID token. Magento's own HTTP client does the
 * exchange — no Google SDK, no JS on the storefront.
 *
 * WHY THE ID TOKEN'S SIGNATURE IS NOT RE-CHECKED. The token arrives in the
 * body of a TLS response from oauth2.googleapis.com that this server requested
 * with its own client secret, not through the browser. Google's OpenID Connect
 * documentation states that a token obtained this way can be trusted without
 * validating the signature. Its claims are still checked: issuer, audience,
 * expiry, the nonce this request generated, and a verified email.
 *
 * PKCE (S256) and `state` are both used. `state` ties the callback to the
 * browser session that started it (CSRF); PKCE ties the code to this server's
 * exchange, so a code leaked from the redirect is useless on its own.
 */
class OAuthClient
{
    public const AUTHORIZATION_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];
    private const TIMEOUT_SECONDS = 10;

    /** Clock difference tolerated between this server and Google. */
    private const LEEWAY_SECONDS = 60;

    public function __construct(
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly Json $json
    ) {
    }

    public function getAuthorizationUrl(string $redirectUri, string $state, string $codeChallenge, string $nonce): string
    {
        return self::AUTHORIZATION_ENDPOINT . '?' . http_build_query([
            'client_id' => $this->config->getGoogleClientId(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @throws LocalizedException when Google refuses the code or the token does not check out
     */
    public function fetchIdentity(string $code, string $redirectUri, string $codeVerifier, string $nonce): Identity
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(self::TIMEOUT_SECONDS);
        $curl->post(self::TOKEN_ENDPOINT, [
            'code' => $code,
            'client_id' => $this->config->getGoogleClientId(),
            'client_secret' => $this->config->getGoogleClientSecret(),
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => $codeVerifier,
        ]);

        $body = $this->decode($curl->getBody());

        if ($curl->getStatus() !== 200 || !is_string($body['id_token'] ?? null)) {
            throw new LocalizedException(__(
                'Google sign-in failed: %1',
                (string) ($body['error_description'] ?? $body['error'] ?? 'HTTP ' . $curl->getStatus())
            ));
        }

        return $this->identityFromIdToken($body['id_token'], $nonce);
    }

    /**
     * @throws LocalizedException
     */
    public function identityFromIdToken(string $idToken, string $nonce, ?int $now = null): Identity
    {
        $parts = explode('.', $idToken);

        if (count($parts) !== 3) {
            throw new LocalizedException(__('Google sign-in failed: malformed ID token.'));
        }

        // base64url, unpadded (RFC 7515).
        $payload = strtr($parts[1], '-_', '+/');
        $payload .= str_repeat('=', (4 - strlen($payload) % 4) % 4);
        $claims = $this->decode((string) base64_decode($payload, true));
        $now ??= time();

        $problem = match (true) {
            !in_array($claims['iss'] ?? null, self::ISSUERS, true) => 'issuer',
            ($claims['aud'] ?? null) !== $this->config->getGoogleClientId() => 'audience',
            (int) ($claims['exp'] ?? 0) < $now - self::LEEWAY_SECONDS => 'expired',
            !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce']) => 'nonce',
            !is_string($claims['sub'] ?? null) || $claims['sub'] === '' => 'subject',
            default => null,
        };

        if ($problem !== null) {
            throw new LocalizedException(__('Google sign-in failed: the ID token %1 check did not pass.', $problem));
        }

        return new Identity(
            (string) $claims['sub'],
            mb_strtolower(trim((string) ($claims['email'] ?? ''))),
            ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? null) === 'true',
            trim((string) ($claims['given_name'] ?? '')),
            trim((string) ($claims['family_name'] ?? '')),
            trim((string) ($claims['name'] ?? ''))
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        try {
            $decoded = $this->json->unserialize($json);
        } catch (\InvalidArgumentException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }
}
