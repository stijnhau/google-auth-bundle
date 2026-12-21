<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\OAuth;

/**
 * The userinfo claims a sign-in needs, see
 * https://developers.google.com/identity/openid-connect/openid-connect#obtainuserinfo.
 * $id is the "sub" claim: stable and unique per Google account, unlike the
 * email address (a Workspace admin can reassign one).
 */
final readonly class GoogleUser
{
    public function __construct(
        public string $id,
        public string $email,
        public bool $emailVerified,
        public string $name = '',
        public string $givenName = '',
        public string $familyName = '',
        public ?string $hostedDomain = null,
    ) {
    }

    /**
     * Google's own advice on which addresses to trust: a gmail.com address,
     * or a verified address in a Workspace domain (the "hd" claim). Any other
     * verified address was only verified once, when it was added, and may
     * have changed hands since.
     */
    public function isEmailTrustworthy(): bool
    {
        if ('' === $this->email) {
            return false;
        }
        if (str_ends_with(strtolower($this->email), '@gmail.com')) {
            return true;
        }

        return null !== $this->hostedDomain && $this->emailVerified;
    }
}
