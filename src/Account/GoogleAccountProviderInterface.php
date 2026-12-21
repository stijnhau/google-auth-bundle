<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Account;

use Stijnhau\GoogleAuthBundle\OAuth\GoogleUser;
use Symfony\Component\HttpFoundation\Request;

/**
 * What the app implements: how to find, link and create its users. The
 * bundle decides when (GoogleAccountLinker), the app decides how. Register
 * it with #[AsAlias(GoogleAccountProviderInterface::class)].
 */
interface GoogleAccountProviderInterface
{
    public function findByGoogleId(string $googleId): ?GoogleAccountUserInterface;

    public function findByEmail(string $email): ?GoogleAccountUserInterface;

    /**
     * Store $googleUser->id on $user, plus whatever else $reason calls for, and save it.
     */
    public function link(GoogleAccountUserInterface $user, GoogleUser $googleUser, LinkReason $reason): void;

    /**
     * A first "Sign in with Google": create, link and save a new account, or
     * throw GoogleSignUpRequiredException to ask the user for more first.
     *
     * @param string|null $trustedEmail $googleUser->email if it can be trusted
     *                                  (see the bundle's email_trust option), null if not:
     *                                  then no account of this app uses that address yet
     *                                  only because it was never checked
     */
    public function createAccount(GoogleUser $googleUser, ?string $trustedEmail, Request $request): GoogleAccountUserInterface;
}
