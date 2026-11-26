<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Test\Unit\Model\Google;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Spartrak\SocialLogin\Model\Config;
use Spartrak\SocialLogin\Model\Google\OAuthClient;

/**
 * @covers \Spartrak\SocialLogin\Model\Google\OAuthClient
 */
class OAuthClientTest extends TestCase
{
    private const CLIENT_ID = 'client-123.apps.googleusercontent.com';
    private const NOW = 1_800_000_000;

    private ?Curl $curl = null;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists('Magento\Framework\HTTP\Client\CurlFactory')) {
            eval('namespace Magento\Framework\HTTP\Client;'
                . ' class CurlFactory { public function create(array $data = []) { return null; } }');
        }
    }

    private function client(): OAuthClient
    {
        $config = $this->createMock(Config::class);
        $config->method('getGoogleClientId')->willReturn(self::CLIENT_ID);
        $config->method('getGoogleClientSecret')->willReturn('secret');

        $factory = $this->getMockBuilder('Magento\Framework\HTTP\Client\CurlFactory')
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $factory->method('create')->willReturnCallback(fn () => $this->curl);

        return new OAuthClient($config, $factory, new Json());
    }

    /**
     * @param array<string, mixed> $claims
     */
    private static function token(array $claims): string
    {
        $part = static fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');

        return $part(['alg' => 'RS256']) . '.' . $part($claims) . '.signature';
    }

    /**
     * @return array<string, mixed>
     */
    private static function claims(array $override = []): array
    {
        return $override + [
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'exp' => self::NOW + 3600,
            'nonce' => 'n0nce',
            'sub' => '1098765',
            'email' => 'Shopper@Example.com',
            'email_verified' => true,
            'given_name' => 'محمد',
            'family_name' => 'علي',
            'name' => 'محمد علي',
        ];
    }

    public function testValidTokenBecomesIdentity(): void
    {
        $identity = $this->client()->identityFromIdToken(self::token(self::claims()), 'n0nce', self::NOW);

        self::assertSame('1098765', $identity->subject);
        self::assertSame('shopper@example.com', $identity->email);
        self::assertTrue($identity->emailVerified);
        self::assertSame('محمد', $identity->givenName);
        self::assertSame('علي', $identity->familyName);
    }

    /**
     * @dataProvider badClaims
     * @param array<string, mixed> $override
     */
    public function testRejects(array $override): void
    {
        $this->expectException(LocalizedException::class);

        $this->client()->identityFromIdToken(self::token(self::claims($override)), 'n0nce', self::NOW);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function badClaims(): array
    {
        return [
            'another issuer' => [['iss' => 'https://evil.example']],
            'another client' => [['aud' => 'someone-else']],
            'expired' => [['exp' => self::NOW - 3600]],
            'replayed nonce' => [['nonce' => 'other']],
            'no subject' => [['sub' => '']],
        ];
    }

    public function testRejectsMalformedToken(): void
    {
        $this->expectException(LocalizedException::class);

        $this->client()->identityFromIdToken('not-a-jwt', 'n0nce', self::NOW);
    }

    public function testUnverifiedEmailIsReportedNotTrusted(): void
    {
        $identity = $this->client()->identityFromIdToken(
            self::token(self::claims(['email_verified' => false])),
            'n0nce',
            self::NOW
        );

        self::assertFalse($identity->emailVerified);
    }

    public function testCodeExchangeErrorSurfacesGooglesReason(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->curl->method('getStatus')->willReturn(400);
        $this->curl->method('getBody')->willReturn('{"error":"invalid_grant","error_description":"Bad Request"}');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Bad Request');

        $this->client()->fetchIdentity('code', 'https://store/cb', 'verifier', 'n0nce');
    }

    public function testCodeExchangeSendsPkceVerifier(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->curl->method('getStatus')->willReturn(200);
        $this->curl->method('getBody')->willReturn((string) json_encode(['id_token' => self::token(self::claims([
            'exp' => time() + 3600,
        ]))]));
        $this->curl->expects(self::once())->method('post')->with(
            OAuthClient::TOKEN_ENDPOINT,
            self::callback(static fn (array $params): bool => $params['code_verifier'] === 'verifier'
                && $params['grant_type'] === 'authorization_code'
                && $params['redirect_uri'] === 'https://store/cb')
        );

        self::assertSame('1098765', $this->client()->fetchIdentity('code', 'https://store/cb', 'verifier', 'n0nce')->subject);
    }

    public function testAuthorizationUrlCarriesStatePkceAndNonce(): void
    {
        $url = $this->client()->getAuthorizationUrl('https://store/ar/social-auth/google/callback/', 'st', 'ch', 'nn');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith(OAuthClient::AUTHORIZATION_ENDPOINT, $url);
        self::assertSame(['st', 'ch', 'S256', 'nn', 'code', self::CLIENT_ID], [
            $query['state'], $query['code_challenge'], $query['code_challenge_method'],
            $query['nonce'], $query['response_type'], $query['client_id'],
        ]);
    }
}
