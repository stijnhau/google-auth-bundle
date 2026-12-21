<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Controller;

use Stijnhau\GoogleAuthBundle\Account\GoogleAccountLinker;
use Stijnhau\GoogleAuthBundle\Account\GoogleAccountUserInterface;
use Stijnhau\GoogleAuthBundle\Exception\GoogleAccountException;
use Stijnhau\GoogleAuthBundle\Exception\GoogleOAuthException;
use Stijnhau\GoogleAuthBundle\Exception\GoogleSignUpRequiredException;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClientInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Sign in with Google" and "link your Google account" share the OAuth
 * round trip and the callback, so Google needs one redirect URI. Which of
 * the two it is travels in the session, next to the CSRF state.
 */
final readonly class GoogleAuthController
{
    public const string CALLBACK_ROUTE = 'stijnhau_google_auth_check';
    public const string DOMAIN = 'StijnhauGoogleAuthBundle';

    private const string SESSION_STATE = '_stijnhau_google_auth.state';
    private const string SESSION_INTENT = '_stijnhau_google_auth.intent';
    private const string SESSION_LINKING = '_stijnhau_google_auth.linking';
    private const string INTENT_SIGN_IN = 'sign_in';
    private const string INTENT_LINK = 'link';

    public function __construct(
        private GoogleOAuthClientInterface $client,
        private GoogleAccountLinker $linker,
        private Security $security,
        private UrlGeneratorInterface $urls,
        private ?TranslatorInterface $translator,
        private string $firewall,
        private ?string $authenticator,
        private bool $requireVerifiedEmail,
        private string $loginRoute,
        private ?string $targetRoute,
        private ?string $linkTargetRoute,
    ) {
    }

    public function signIn(Request $request): Response
    {
        return $this->start($request, self::INTENT_SIGN_IN, null);
    }

    public function link(Request $request): Response
    {
        $user = $this->security->getUser();
        if (!$user instanceof GoogleAccountUserInterface) {
            return $this->fail($request, 'stijnhau_google_auth.must_be_logged_in', $this->loginRoute);
        }

        return $this->start($request, self::INTENT_LINK, $user->getUserIdentifier());
    }

    public function check(Request $request): Response
    {
        $session = $request->getSession();
        $expectedState = $session->get(self::SESSION_STATE);
        $intent = $session->get(self::SESSION_INTENT, self::INTENT_SIGN_IN);
        $linking = $session->get(self::SESSION_LINKING);
        $session->remove(self::SESSION_STATE);
        $session->remove(self::SESSION_INTENT);
        $session->remove(self::SESSION_LINKING);

        $isLink = self::INTENT_LINK === $intent;
        $back = $isLink ? $this->linkTarget() : $this->loginRoute;

        $state = $request->query->getString('state');
        if ('' === $state || !\is_string($expectedState) || !hash_equals($expectedState, $state)) {
            return $this->fail($request, 'stijnhau_google_auth.failed', $back);
        }

        // No code: declined on Google's consent screen (?error=access_denied)
        // or a malformed callback. Back to where they came from, unchanged.
        $code = $request->query->getString('code');
        if ('' === $code) {
            return $this->redirect($back);
        }

        try {
            $googleUser = $this->client->fetchUser($code, $this->callbackUrl());
        } catch (GoogleOAuthException) {
            return $this->fail($request, 'stijnhau_google_auth.failed', $back);
        }

        if ($this->requireVerifiedEmail && !$googleUser->emailVerified) {
            return $this->fail($request, 'stijnhau_google_auth.email_not_verified', $back);
        }

        if ($isLink) {
            // Still the user who started linking: not signed out, or in as
            // someone else, in another tab meanwhile.
            $user = $this->security->getUser();
            if (!$user instanceof GoogleAccountUserInterface || $user->getUserIdentifier() !== $linking) {
                return $this->fail($request, 'stijnhau_google_auth.must_be_logged_in', $this->loginRoute);
            }

            try {
                $this->linker->link($user, $googleUser);
            } catch (GoogleAccountException $exception) {
                return $this->fail($request, $exception->getMessage(), $back);
            }

            $this->flash($request, 'success', $this->trans('stijnhau_google_auth.linked'));

            return $this->redirect($back);
        }

        try {
            $user = $this->linker->signIn($googleUser, $request);
        } catch (GoogleAccountException $exception) {
            return $this->fail($request, $exception->getMessage(), $back);
        } catch (GoogleSignUpRequiredException $signUp) {
            return $signUp->response;
        }

        try {
            $response = $this->security->login($user, $this->authenticator, $this->firewall);
        } catch (AccountStatusException $exception) {
            $this->flash($request, 'error', $this->trans($exception->getMessageKey(), $exception->getMessageData(), 'security'));

            return $this->redirect($this->loginRoute);
        }

        return $response ?? (null !== $this->targetRoute ? $this->redirect($this->targetRoute) : new RedirectResponse($request->getUriForPath('/')));
    }

    private function start(Request $request, string $intent, ?string $linking): Response
    {
        $back = self::INTENT_LINK === $intent ? $this->linkTarget() : $this->loginRoute;
        if (!$this->client->isConfigured()) {
            return $this->fail($request, 'stijnhau_google_auth.not_configured', $back);
        }

        $state = bin2hex(random_bytes(32));
        $session = $request->getSession();
        $session->set(self::SESSION_STATE, $state);
        $session->set(self::SESSION_INTENT, $intent);
        $session->set(self::SESSION_LINKING, $linking);

        return new RedirectResponse($this->client->getAuthorizationUrl($this->callbackUrl(), $state));
    }

    private function callbackUrl(): string
    {
        return $this->urls->generate(self::CALLBACK_ROUTE, [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function linkTarget(): string
    {
        return $this->linkTargetRoute ?? $this->targetRoute ?? $this->loginRoute;
    }

    private function fail(Request $request, string $messageKey, string $route): Response
    {
        $this->flash($request, 'error', $this->trans($messageKey));

        return $this->redirect($route);
    }

    private function redirect(string $route): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route));
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function trans(string $key, array $parameters = [], string $domain = self::DOMAIN): string
    {
        return null !== $this->translator ? $this->translator->trans($key, $parameters, $domain) : strtr($key, $parameters);
    }
}
