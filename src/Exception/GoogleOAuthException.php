<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Exception;

/**
 * Anything that keeps GoogleOAuthClientInterface::fetchUser() from returning
 * a GoogleUser: a rejected or expired code, a network error, a malformed
 * response. The controller shows one generic "try again" message for all of them.
 */
final class GoogleOAuthException extends \RuntimeException
{
}
