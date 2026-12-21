<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Test;

use Stijnhau\GoogleAuthBundle\Exception\GoogleOAuthException;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClientInterface;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleUser;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * For app tests: never touches the network. Install it after createClient():
 *
 *     $google = FakeGoogleOAuthClient::install(static::getContainer());
 *     $google->nextUser = new GoogleUser('sub-1', 'alice@example.com', true, 'Alice');
 *     $google->completeFlow($client, '/login/google');
 */
final class FakeGoogleOAuthClient implements GoogleOAuthClientInterface
{
    public bool $configured = true;
    public bool $throwOnFetch = false;
    public ?GoogleUser $nextUser = null;

    public static function install(ContainerInterface $container): self
    {
        $fake = new self();
        $container->set(GoogleOAuthClientInterface::class, $fake);

        return $fake;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function getAuthorizationUrl(string $redirectUri, string $state): string
    {
        return 'https://accounts.google.test/o/oauth2/v2/auth?'.http_build_query(['redirect_uri' => $redirectUri, 'state' => $state]);
    }

    public function fetchUser(string $code, string $redirectUri): GoogleUser
    {
        if ($this->throwOnFetch) {
            throw new GoogleOAuthException('Fake Google OAuth failure.');
        }
        if (null === $this->nextUser) {
            throw new GoogleOAuthException('FakeGoogleOAuthClient::$nextUser was never set.');
        }

        return $this->nextUser;
    }

    /**
     * The whole round trip: $startPath redirects to "Google" with a fresh
     * state, and the callback gets that state back with a throwaway code.
     * Leaves the callback's response in $client.
     */
    public function completeFlow(KernelBrowser $client, string $startPath): void
    {
        $client->request('GET', $startPath);
        $location = (string) $client->getResponse()->headers->get('Location');
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        if (!isset($query['state'], $query['redirect_uri']) || !\is_string($query['state']) || !\is_string($query['redirect_uri'])) {
            throw new \LogicException(\sprintf('%s did not redirect to Google (Location: "%s").', $startPath, $location));
        }

        $client->request('GET', $query['redirect_uri'].'?'.http_build_query(['state' => $query['state'], 'code' => 'fake-authorization-code']));
    }
}
