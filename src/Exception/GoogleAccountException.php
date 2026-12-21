<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Exception;

/**
 * A Google identity that can't be used for what was asked. getMessage() is
 * a translation key in the StijnhauGoogleAuthBundle domain.
 */
final class GoogleAccountException extends \RuntimeException
{
    /** Linking: this Google account already signs in to a different account. */
    public const string ALREADY_LINKED_ELSEWHERE = 'stijnhau_google_auth.already_linked_elsewhere';

    /** Signing in: the account with this email address is linked to a different Google account. */
    public const string EMAIL_LINKED_TO_OTHER_GOOGLE_ACCOUNT = 'stijnhau_google_auth.email_linked_to_other_google_account';

    public static function alreadyLinkedElsewhere(): self
    {
        return new self(self::ALREADY_LINKED_ELSEWHERE);
    }

    public static function emailLinkedToOtherGoogleAccount(): self
    {
        return new self(self::EMAIL_LINKED_TO_OTHER_GOOGLE_ACCOUNT);
    }
}
