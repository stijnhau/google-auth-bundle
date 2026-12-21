<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\OAuth;

use Stijnhau\GoogleAuthBundle\Exception\GoogleOAuthException;

/**
 * The OAuth2/OpenID Connect side: the consent-screen URL, and an
 * authorization code turned into a GoogleUser. Tests swap in
 * Test\FakeGoogleOAuthClient, which never touches the network.
 */
interface GoogleOAuthClientInterface
{
    /**
     * False while no client id is set: the app hides its "Sign in with
     * Google" button instead of offering a broken one.
     */
    public function isConfigured(): bool;

    public function getAuthorizationUrl(string $redirectUri, string $state): string;

    /**
     * @throws GoogleOAuthException if the code can't be exchanged, or the userinfo response is unusable
     */
    public function fetchUser(string $code, string $redirectUri): GoogleUser;
}
