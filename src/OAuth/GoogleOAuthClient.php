<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\OAuth;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stijnhau\GoogleAuthBundle\Exception\GoogleOAuthException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google's authorization-code flow with the "openid email profile" scopes,
 * over HttpClient rather than an SDK.
 */
final class GoogleOAuthClient implements GoogleOAuthClientInterface
{
    private const string AUTHORIZATION_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const string TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const string USERINFO_ENDPOINT = 'https://www.googleapis.com/oauth2/v3/userinfo';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly HttpClientInterface $httpClient,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function isConfigured(): bool
    {
        return '' !== $this->clientId;
    }

    public function getAuthorizationUrl(string $redirectUri, string $state): string
    {
        return self::AUTHORIZATION_ENDPOINT.'?'.http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            // No refresh token: the access token is used once, right away.
            'access_type' => 'online',
        ]);
    }

    public function fetchUser(string $code, string $redirectUri): GoogleUser
    {
        $accessToken = $this->exchangeCodeForAccessToken($code, $redirectUri);

        try {
            $payload = $this->httpClient->request('GET', self::USERINFO_ENDPOINT, ['auth_bearer' => $accessToken])->toArray();
        } catch (HttpClientExceptionInterface $exception) {
            $this->logger->warning('Google userinfo request failed.', ['exception' => $exception]);

            throw new GoogleOAuthException('Failed to fetch the Google user profile.', previous: $exception);
        }

        $id = $payload['sub'] ?? null;
        $email = $payload['email'] ?? null;
        if (!\is_string($id) || '' === $id || !\is_string($email) || '' === $email) {
            throw new GoogleOAuthException('Google userinfo response was missing sub/email.');
        }

        return new GoogleUser(
            id: $id,
            email: $email,
            emailVerified: true === ($payload['email_verified'] ?? false),
            name: self::string($payload, 'name'),
            givenName: self::string($payload, 'given_name'),
            familyName: self::string($payload, 'family_name'),
            hostedDomain: '' !== self::string($payload, 'hd') ? self::string($payload, 'hd') : null,
        );
    }

    private function exchangeCodeForAccessToken(string $code, string $redirectUri): string
    {
        try {
            $payload = $this->httpClient->request('POST', self::TOKEN_ENDPOINT, [
                'body' => [
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'code' => $code,
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => $redirectUri,
                ],
            ])->toArray();
        } catch (HttpClientExceptionInterface $exception) {
            $this->logger->warning('Google token exchange failed.', ['exception' => $exception]);

            throw new GoogleOAuthException('Failed to exchange the authorization code.', previous: $exception);
        }

        $accessToken = $payload['access_token'] ?? null;
        if (!\is_string($accessToken) || '' === $accessToken) {
            throw new GoogleOAuthException('Google token response was missing an access token.');
        }

        return $accessToken;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function string(array $payload, string $key): string
    {
        return \is_string($payload[$key] ?? null) ? $payload[$key] : '';
    }
}
