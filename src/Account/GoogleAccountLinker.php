<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Account;

use Stijnhau\GoogleAuthBundle\Exception\GoogleAccountException;
use Stijnhau\GoogleAuthBundle\Exception\GoogleSignUpRequiredException;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleUser;
use Symfony\Component\HttpFoundation\Request;

/**
 * Which account a Google identity belongs to.
 */
final readonly class GoogleAccountLinker
{
    /** Trust the email_verified claim. */
    public const string TRUST_VERIFIED = 'verified';

    /** Only trust what Google advises to: see GoogleUser::isEmailTrustworthy(). */
    public const string TRUST_STRICT = 'strict';

    public function __construct(
        private GoogleAccountProviderInterface $provider,
        private string $emailTrust = self::TRUST_VERIFIED,
        private bool $linkByEmail = true,
    ) {
        if (!\in_array($emailTrust, [self::TRUST_VERIFIED, self::TRUST_STRICT], true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown email trust "%s".', $emailTrust));
        }
    }

    /**
     * "Sign in with Google": the account already linked to this Google
     * identity, else the unlinked account with its (trusted) email address,
     * now linked, else a new account. With link_by_email off, an account with
     * that address is refused instead: its owner signs in as usual and links
     * Google from there.
     *
     * @throws GoogleAccountException        if an account with that email address can't be used
     * @throws GoogleSignUpRequiredException from the provider, if the app asks for more before it creates the account
     */
    public function signIn(GoogleUser $googleUser, Request $request): GoogleAccountUserInterface
    {
        $linked = $this->provider->findByGoogleId($googleUser->id);
        if (null !== $linked) {
            return $linked;
        }

        $email = $this->trustedEmail($googleUser);
        $byEmail = null !== $email ? $this->provider->findByEmail($email) : null;
        if (null === $byEmail) {
            return $this->provider->createAccount($googleUser, $email, $request);
        }

        if (!$this->linkByEmail) {
            throw GoogleAccountException::emailInUse();
        }

        // An address can be reassigned at Google: a new identity claiming
        // it must not take over an account another one is linked to.
        if (null !== $byEmail->getGoogleId()) {
            throw GoogleAccountException::emailLinkedToOtherGoogleAccount();
        }

        $this->provider->link($byEmail, $googleUser, LinkReason::EmailMatch);

        return $byEmail;
    }

    /**
     * Links $googleUser to the signed-in $user, replacing a Google account
     * linked before. Linking the same one again changes nothing.
     *
     * @throws GoogleAccountException if this Google account is linked to a different account
     */
    public function link(GoogleAccountUserInterface $user, GoogleUser $googleUser): void
    {
        $linked = $this->provider->findByGoogleId($googleUser->id);
        if (null !== $linked) {
            if ($linked->getUserIdentifier() !== $user->getUserIdentifier()) {
                throw GoogleAccountException::alreadyLinkedElsewhere();
            }

            return;
        }

        $this->provider->link($user, $googleUser, LinkReason::Explicit);
    }

    public function trustedEmail(GoogleUser $googleUser): ?string
    {
        $trusted = match ($this->emailTrust) {
            self::TRUST_STRICT => $googleUser->isEmailTrustworthy(),
            default => $googleUser->emailVerified && '' !== $googleUser->email,
        };

        return $trusted ? mb_strtolower($googleUser->email) : null;
    }
}
