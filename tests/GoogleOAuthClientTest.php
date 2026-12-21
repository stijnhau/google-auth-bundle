<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests;

use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClient;
use Stijnhau\GoogleAuthBundle\Exception\GoogleOAuthException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GoogleOAuthClientTest extends TestCase
{
    public function testIsOnlyConfiguredWithAClientId(): void
    {
        self::assertFalse((new GoogleOAuthClient('', '', new MockHttpClient(), new NullLogger()))->isConfigured());
        self::assertTrue($this->client(new MockHttpClient())->isConfigured());
    }

    public function testTheAuthorizationUrlCarriesTheClientRedirectAndState(): void
    {
        $url = $this->client(new MockHttpClient())->getAuthorizationUrl('https://app.test/auth/google/callback', 'state-123');

        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('client-id', $query['client_id']);
        self::assertSame('https://app.test/auth/google/callback', $query['redirect_uri']);
        self::assertSame('code', $query['response_type']);
        self::assertSame('openid email profile', $query['scope']);
        self::assertSame('state-123', $query['state']);
    }

    public function testFetchUserExchangesTheCodeThenReadsTheProfile(): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options];

            return match ($url) {
                'https://oauth2.googleapis.com/token' => new MockResponse(json_encode(['access_token' => 'access-abc'])),
                'https://www.googleapis.com/oauth2/v3/userinfo' => new MockResponse(json_encode([
                    'sub' => 'google-42',
                    'email' => 'player@example.com',
                    'email_verified' => true,
                    'name' => 'Player One',
                    'given_name' => 'Player',
                    'family_name' => 'One',
                    'hd' => 'example.com',
                ])),
            };
        });

        $user = $this->client($httpClient)->fetchUser('auth-code', 'https://app.test/callback');

        self::assertSame('google-42', $user->id);
        self::assertSame('player@example.com', $user->email);
        self::assertTrue($user->emailVerified);
        self::assertSame('Player One', $user->name);
        self::assertSame('Player', $user->givenName);
        self::assertSame('One', $user->familyName);
        self::assertSame('example.com', $user->hostedDomain);

        [$tokenMethod, , $tokenOptions] = $requests[0];
        self::assertSame('POST', $tokenMethod);
        parse_str($tokenOptions['body'], $tokenBody);
        self::assertSame(['client_id' => 'client-id', 'client_secret' => 'client-secret', 'code' => 'auth-code', 'grant_type' => 'authorization_code', 'redirect_uri' => 'https://app.test/callback'], $tokenBody);

        [, , $profileOptions] = $requests[1];
        self::assertContains('Authorization: Bearer access-abc', $profileOptions['headers']);
    }

    public function testAnUnverifiedEmailWithoutANameIsPassedThroughAsSuch(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse(json_encode(['access_token' => 'access-abc'])),
            new MockResponse(json_encode(['sub' => 'google-42', 'email' => 'player@example.com'])),
        ]);

        $user = $this->client($httpClient)->fetchUser('auth-code', 'https://app.test/callback');

        self::assertFalse($user->emailVerified);
        self::assertSame('', $user->name);
        self::assertNull($user->hostedDomain);
    }

    public function testAFailedTokenExchangeIsReportedAsAGoogleError(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"error":"invalid_grant"}', ['http_code' => 400]));

        $this->expectException(GoogleOAuthException::class);
        $this->expectExceptionMessage('Failed to exchange the authorization code.');

        $this->client($httpClient)->fetchUser('expired-code', 'https://app.test/callback');
    }

    public function testATokenResponseWithoutAnAccessTokenIsRejected(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(json_encode(['token_type' => 'Bearer'])));

        $this->expectException(GoogleOAuthException::class);
        $this->expectExceptionMessage('missing an access token');

        $this->client($httpClient)->fetchUser('auth-code', 'https://app.test/callback');
    }

    public function testAFailedProfileRequestIsReportedAsAGoogleError(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse(json_encode(['access_token' => 'access-abc'])),
            new MockResponse('', ['http_code' => 503]),
        ]);

        $this->expectException(GoogleOAuthException::class);
        $this->expectExceptionMessage('Failed to fetch the Google user profile.');

        $this->client($httpClient)->fetchUser('auth-code', 'https://app.test/callback');
    }

    public function testAProfileWithoutAnEmailIsRejected(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse(json_encode(['access_token' => 'access-abc'])),
            new MockResponse(json_encode(['sub' => 'google-42'])),
        ]);

        $this->expectException(GoogleOAuthException::class);
        $this->expectExceptionMessage('missing sub/email');

        $this->client($httpClient)->fetchUser('auth-code', 'https://app.test/callback');
    }

    private function client(MockHttpClient $httpClient): GoogleOAuthClient
    {
        return new GoogleOAuthClient('client-id', 'client-secret', $httpClient, new NullLogger());
    }
}
