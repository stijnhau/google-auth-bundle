<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Exception;

use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown by GoogleAccountProviderInterface::createAccount() when the app
 * needs more from the user before it creates the account (a username, say):
 * the controller answers with $response instead of signing in. The app keeps
 * the GoogleUser, e.g. in the session, finishes the sign-up itself and signs
 * the user in with Security::login().
 */
final class GoogleSignUpRequiredException extends \RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('More is needed before this Google account can sign up.');
    }
}
