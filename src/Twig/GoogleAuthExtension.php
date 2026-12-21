<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Twig;

use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClientInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class GoogleAuthExtension extends AbstractExtension
{
    public function __construct(private readonly GoogleOAuthClientInterface $client)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('google_auth_enabled', $this->client->isConfigured(...))];
    }
}
