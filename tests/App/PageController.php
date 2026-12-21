<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests\App;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Every page the bundle redirects to: which page, who is signed in, and the flashes.
 */
final readonly class PageController
{
    public function __construct(private Security $security)
    {
    }

    public function page(Request $request, string $page): JsonResponse
    {
        return new JsonResponse([
            'page' => $page,
            'user' => $this->security->getUser()?->getUserIdentifier(),
            'flashes' => $request->getSession()->getFlashBag()->all(),
        ]);
    }
}
