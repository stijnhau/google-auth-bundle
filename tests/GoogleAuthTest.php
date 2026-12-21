<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests;

use Stijnhau\GoogleAuthBundle\Account\GoogleAccountLinker;
use Stijnhau\GoogleAuthBundle\Account\LinkReason;
use Stijnhau\GoogleAuthBundle\Exception\GoogleAccountException;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleUser;
use Stijnhau\GoogleAuthBundle\Test\FakeGoogleOAuthClient;
use Stijnhau\GoogleAuthBundle\Tests\App\TestKernel;
use Stijnhau\GoogleAuthBundle\Tests\App\User;
use Stijnhau\GoogleAuthBundle\Tests\App\Users;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

final class GoogleAuthTest extends WebTestCase
{
    private KernelBrowser $client;
    private FakeGoogleOAuthClient $google;
    private Users $users;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->google = FakeGoogleOAuthClient::install(self::getContainer());
        $this->users = self::getContainer()->get(Users::class);
    }

    public function testAFirstSignInCreatesTheAccountAndSignsIn(): void
    {
        $this->google->nextUser = new GoogleUser('sub-new', 'New@Example.com', true, 'New');

        $this->google->completeFlow($this->client, '/login/google');

        self::assertResponseRedirects('/home');
        self::assertSame(['page' => 'home', 'user' => 'new@example.com', 'flashes' => []], $this->follow());
        self::assertSame('sub-new', $this->users->users['new@example.com']->googleId);
    }

    public function testSigningInAgainUsesTheLinkedAccount(): void
    {
        $this->users->add(new User('old@example.com', 'sub-old'));
        $this->google->nextUser = new GoogleUser('sub-old', 'changed-address@example.com', true);

        $this->google->completeFlow($this->client, '/login/google');

        self::assertSame('old@example.com', $this->follow()['user']);
        self::assertCount(1, $this->users->users);
        self::assertSame([], $this->users->links);
    }

    public function testSigningInLinksTheUnlinkedAccountWithTheSameVerifiedAddress(): void
    {
        $this->users->add(new User('bob@example.com'));
        $this->google->nextUser = new GoogleUser('sub-bob', 'Bob@Example.com', true);

        $this->google->completeFlow($this->client, '/login/google');

        self::assertSame('bob@example.com', $this->follow()['user']);
        self::assertSame([['bob@example.com', 'sub-bob', LinkReason::EmailMatch]], $this->users->links);
        self::assertTrue($this->users->users['bob@example.com']->passwordDropped);
    }

    public function testAnAccountLinkedToAnotherGoogleAccountIsNotTakenOverByItsAddress(): void
    {
        $this->users->add(new User('carol@example.com', 'sub-carol-old'));
        $this->google->nextUser = new GoogleUser('sub-carol-new', 'carol@example.com', true);

        $this->google->completeFlow($this->client, '/login/google');

        self::assertResponseRedirects('/login');
        self::assertSame(['page' => 'login', 'user' => null, 'flashes' => ['error' => ['The account with this email address is already linked to another Google account.']]], $this->follow());
        self::assertSame('sub-carol-old', $this->users->users['carol@example.com']->googleId);
    }

    public function testAnUnverifiedAddressIsRefused(): void
    {
        $this->google->nextUser = new GoogleUser('sub-x', 'x@example.com', false);

        $this->google->completeFlow($this->client, '/login/google');

        self::assertSame(['error' => ["That Google account's email address isn't verified."]], $this->follow()['flashes']);
        self::assertSame([], $this->users->users);
    }

    public function testALockedAccountIsNotSignedIn(): void
    {
        $this->users->add(new User('locked@example.com', 'sub-locked', locked: true));
        $this->google->nextUser = new GoogleUser('sub-locked', 'locked@example.com', true);

        $this->google->completeFlow($this->client, '/login/google');

        self::assertResponseRedirects('/login');
        $page = $this->follow();
        self::assertNull($page['user']);
        self::assertSame(['error' => ['Account is locked.']], $page['flashes']);
    }

    public function testAWrongStateIsRefusedBeforeAskingGoogle(): void
    {
        $this->google->throwOnFetch = true;
        $this->client->request('GET', '/login/google');
        $this->client->request('GET', '/login/google/check?state=forged&code=whatever');

        self::assertResponseRedirects('/login');
        self::assertSame(['error' => ['Something went wrong signing in with Google. Please try again.']], $this->follow()['flashes']);
    }

    public function testTheStateIsOnlyGoodOnce(): void
    {
        $this->google->nextUser = new GoogleUser('sub-once', 'once@example.com', true);
        $this->client->request('GET', '/login/google');
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $query);
        $this->client->request('GET', '/login/google/check?'.http_build_query(['state' => $query['state'], 'code' => 'c']));
        $this->client->request('GET', '/logout');

        $this->client->request('GET', '/login/google/check?'.http_build_query(['state' => $query['state'], 'code' => 'c']));

        self::assertResponseRedirects('/login');
        self::assertNull($this->follow()['user']);
    }

    public function testDecliningOnGoogleGoesBackWithoutAMessage(): void
    {
        $this->client->request('GET', '/login/google');
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $query);
        $this->client->request('GET', '/login/google/check?'.http_build_query(['state' => $query['state'], 'error' => 'access_denied']));

        self::assertResponseRedirects('/login');
        self::assertSame([], $this->follow()['flashes']);
    }

    public function testAGoogleErrorIsReportedGenerically(): void
    {
        $this->google->throwOnFetch = true;

        $this->google->completeFlow($this->client, '/login/google');

        self::assertSame(['error' => ['Something went wrong signing in with Google. Please try again.']], $this->follow()['flashes']);
    }

    public function testNothingHappensWhileGoogleSignInIsNotConfigured(): void
    {
        $this->google->configured = false;

        $this->client->request('GET', '/login/google');

        self::assertResponseRedirects('/login');
        self::assertSame(['error' => ["Google sign-in isn't available right now."]], $this->follow()['flashes']);
    }

    public function testASignedInUserLinksAGoogleAccountWithAnyAddress(): void
    {
        $dave = $this->users->add(new User('dave@example.com'));
        $this->client->loginUser($dave);
        $this->google->nextUser = new GoogleUser('sub-dave', 'dave.personal@example.org', false);

        $this->google->completeFlow($this->client, '/login/google/link');

        self::assertResponseRedirects('/profile');
        self::assertSame(['page' => 'profile', 'user' => 'dave@example.com', 'flashes' => ['error' => ["That Google account's email address isn't verified."]]], $this->follow());

        $this->google->nextUser = new GoogleUser('sub-dave', 'dave.personal@example.org', true);
        $this->google->completeFlow($this->client, '/login/google/link');

        self::assertSame(['page' => 'profile', 'user' => 'dave@example.com', 'flashes' => ['success' => ['Your Google account has been linked.']]], $this->follow());
        self::assertSame([['dave@example.com', 'sub-dave', LinkReason::Explicit]], $this->users->links);
        self::assertFalse($dave->passwordDropped);
    }

    public function testLinkingAnotherGoogleAccountReplacesTheFirstAndLinkingAgainChangesNothing(): void
    {
        $erin = $this->users->add(new User('erin@example.com', 'sub-erin-old'));
        $this->client->loginUser($erin);

        $this->google->nextUser = new GoogleUser('sub-erin-new', 'erin@example.com', true);
        $this->google->completeFlow($this->client, '/login/google/link');
        $this->google->completeFlow($this->client, '/login/google/link');

        self::assertSame('sub-erin-new', $erin->googleId);
        self::assertCount(1, $this->users->links);
    }

    public function testAGoogleAccountLinkedToSomeoneElseIsNotMoved(): void
    {
        $this->users->add(new User('frank@example.com', 'sub-shared'));
        $grace = $this->users->add(new User('grace@example.com'));
        $this->client->loginUser($grace);
        $this->google->nextUser = new GoogleUser('sub-shared', 'shared@example.com', true);

        $this->google->completeFlow($this->client, '/login/google/link');

        self::assertSame(['error' => ['That Google account is already linked to a different account.']], $this->follow()['flashes']);
        self::assertNull($grace->googleId);
        self::assertSame('sub-shared', $this->users->users['frank@example.com']->googleId);
    }

    public function testLinkingNeedsASignedInUser(): void
    {
        $this->client->request('GET', '/login/google/link');

        self::assertResponseRedirects('/login');
        self::assertSame(['error' => ['You need to be logged in to link a Google account.']], $this->follow()['flashes']);
    }

    public function testLinkingIsRefusedWhenSomeoneElseSignedInMeanwhile(): void
    {
        $this->client->loginUser($this->users->add(new User('heidi@example.com')));
        $this->client->request('GET', '/login/google/link');
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $query);

        $this->client->loginUser($this->users->add(new User('ivan@example.com')));
        $this->google->nextUser = new GoogleUser('sub-heidi', 'heidi@example.com', true);
        $this->client->request('GET', '/login/google/check?'.http_build_query(['state' => $query['state'], 'code' => 'c']));

        self::assertResponseRedirects('/login');
        self::assertSame([], $this->users->links);
    }

    public function testStrictEmailTrustOnlyMatchesAddressesGoogleVouchesFor(): void
    {
        $this->users->add(new User('judy@outlook.example'));
        $linker = new GoogleAccountLinker($this->users, GoogleAccountLinker::TRUST_STRICT);

        $user = $linker->signIn(new GoogleUser('sub-judy', 'judy@outlook.example', true), new Request());

        self::assertSame('sub-judy@google.invalid', $user->getUserIdentifier());
        self::assertNull($this->users->users['judy@outlook.example']->googleId);

        $user = $linker->signIn(new GoogleUser('sub-kim', 'kim@gmail.com', false), new Request());
        self::assertSame('kim@gmail.com', $user->getUserIdentifier());
    }

    public function testTheAppCanAskForMoreBeforeCreatingTheAccount(): void
    {
        $this->users->signUpStep = true;
        $this->google->nextUser = new GoogleUser('sub-pending', 'pending@example.com', true);

        $this->google->completeFlow($this->client, '/login/google');

        self::assertResponseRedirects('/sign-up');
        self::assertSame('sub-pending', $this->client->getRequest()->getSession()->get('pending_google_id'));
        self::assertSame([], $this->users->users);
    }

    public function testWithoutLinkByEmailAnAccountWithTheSameAddressIsRefused(): void
    {
        $this->users->add(new User('lena@example.com'));
        $linker = new GoogleAccountLinker($this->users, linkByEmail: false);

        try {
            $linker->signIn(new GoogleUser('sub-lena', 'Lena@example.com', true), new Request());
            self::fail('Expected the sign-in to be refused.');
        } catch (GoogleAccountException $e) {
            self::assertSame(GoogleAccountException::EMAIL_IN_USE, $e->getMessage());
        }

        self::assertNull($this->users->users['lena@example.com']->googleId);
        self::assertCount(1, $this->users->users);
        self::assertSame(
            'An account with this email address already exists. Log in with your password, then link your Google account from your settings.',
            self::getContainer()->get('translator')->trans(GoogleAccountException::EMAIL_IN_USE, [], 'StijnhauGoogleAuthBundle'),
        );
    }

    public function testTheMessagesComeInEnglishDutchAndFrench(): void
    {
        $translator = self::getContainer()->get('translator');
        foreach (['nl' => 'Je Google-account is gekoppeld.', 'fr' => 'Votre compte Google a été lié.'] as $locale => $linked) {
            self::assertSame($linked, $translator->trans('stijnhau_google_auth.linked', [], 'StijnhauGoogleAuthBundle', $locale));
        }
    }

    public function testTheTwigFunctionTellsWhetherGoogleSignInIsOn(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertSame('on', $twig->createTemplate('{{ google_auth_enabled() ? "on" : "off" }}')->render());
    }

    /**
     * @return array{page: string, user: ?string, flashes: array<string, list<string>>}
     */
    private function follow(): array
    {
        $this->client->followRedirect();

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
