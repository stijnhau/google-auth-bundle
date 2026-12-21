<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests\App;

use Stijnhau\GoogleAuthBundle\Account\GoogleAccountProviderInterface;
use Stijnhau\GoogleAuthBundle\Account\GoogleAccountUserInterface;
use Stijnhau\GoogleAuthBundle\Account\LinkReason;
use Stijnhau\GoogleAuthBundle\Exception\GoogleSignUpRequiredException;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleUser;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\LockedException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The test app's user store, provider and user checker in one, kept in
 * memory across the requests of one test (the client doesn't reboot).
 */
final class Users implements GoogleAccountProviderInterface, UserProviderInterface, UserCheckerInterface
{
    /** @var array<string, User> */
    public array $users = [];

    /** @var list<array{string, string, LinkReason}> */
    public array $links = [];

    /** Ask for more (a username, say) before creating an account. */
    public bool $signUpStep = false;

    public function add(User $user): User
    {
        return $this->users[$user->email] = $user;
    }

    public function findByGoogleId(string $googleId): ?GoogleAccountUserInterface
    {
        foreach ($this->users as $user) {
            if ($googleId === $user->googleId) {
                return $user;
            }
        }

        return null;
    }

    public function findByEmail(string $email): ?GoogleAccountUserInterface
    {
        return $this->users[$email] ?? null;
    }

    public function link(GoogleAccountUserInterface $user, GoogleUser $googleUser, LinkReason $reason): void
    {
        \assert($user instanceof User);
        $user->googleId = $googleUser->id;
        $user->passwordDropped = LinkReason::EmailMatch === $reason;
        $this->links[] = [$user->email, $googleUser->id, $reason];
    }

    public function createAccount(GoogleUser $googleUser, ?string $trustedEmail, Request $request): GoogleAccountUserInterface
    {
        if ($this->signUpStep) {
            $request->getSession()->set('pending_google_id', $googleUser->id);

            throw new GoogleSignUpRequiredException(new RedirectResponse('/sign-up'));
        }

        return $this->add(new User($trustedEmail ?? $googleUser->id.'@google.invalid', $googleUser->id));
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        return $this->users[$identifier] ?? throw new UserNotFoundException();
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class;
    }

    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->locked) {
            throw new LockedException();
        }
    }

    public function checkPostAuth(UserInterface $user, mixed $token = null): void
    {
    }
}
