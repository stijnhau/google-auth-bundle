<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Account;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The app's user: whether, and to which Google account, it is linked.
 * Setting it is up to GoogleAccountProviderInterface::link().
 */
interface GoogleAccountUserInterface extends UserInterface
{
    /**
     * Google's "sub" claim, or null while no Google account is linked.
     */
    public function getGoogleId(): ?string;
}
