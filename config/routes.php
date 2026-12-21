<?php

declare(strict_types=1);

use Stijnhau\GoogleAuthBundle\Controller\GoogleAuthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * /google (sign in), /google/link (link to the signed-in account) and
 * /google/check (the redirect URI to register at Google), e.g.
 *
 * stijnhau_google_auth:
 *     resource: '@StijnhauGoogleAuthBundle/config/routes.php'
 *     prefix: /login
 *
 * All three must be reachable without being signed in (PUBLIC_ACCESS);
 * linking checks for the user itself.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('stijnhau_google_auth_sign_in', '/google')
        ->controller([GoogleAuthController::class, 'signIn'])
        ->methods(['GET']);
    $routes->add('stijnhau_google_auth_link', '/google/link')
        ->controller([GoogleAuthController::class, 'link'])
        ->methods(['GET']);
    $routes->add(GoogleAuthController::CALLBACK_ROUTE, '/google/check')
        ->controller([GoogleAuthController::class, 'check'])
        ->methods(['GET']);
};
