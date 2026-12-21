<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests\App;

use Stijnhau\GoogleAuthBundle\Account\GoogleAccountUserInterface;

final class User implements GoogleAccountUserInterface
{
    public bool $passwordDropped = false;

    public function __construct(
        public string $email,
        public ?string $googleId = null,
        public bool $locked = false,
    ) {
    }

    public function getGoogleId(): ?string
    {
        return $this->googleId;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }
}
