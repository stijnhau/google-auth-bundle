<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Twig;

use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClientInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class GoogleAuthExtension extends AbstractExtension
{
    /**
     * @param \Closure(): GoogleOAuthClientInterface $client
     */
    public function __construct(private readonly \Closure $client)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('google_auth_enabled', fn (): bool => ($this->client)()->isConfigured())];
    }
}
