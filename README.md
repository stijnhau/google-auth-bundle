# stijnhau/google-auth-bundle

"Sign in with Google" for Symfony apps, shared by CityWars, Crime-Life and
F1Manager: the OAuth2/OpenID Connect round trip, signing in (the linked
account, else the unlinked account with the same verified address, else a
new account) and linking a Google account to the account that is signed in.
How users are stored, created and linked stays in the app.

| Piece | What it does |
| --- | --- |
| `OAuth\GoogleOAuthClient` | Authorization-code flow over HttpClient, scopes `openid email profile`. Off while the client id is empty. |
| `OAuth\GoogleUser` | `id` (the `sub` claim), `email`, `emailVerified`, `name`, `givenName`, `familyName`, `hostedDomain`; `isEmailTrustworthy()`. |
| `Account\GoogleAccountProviderInterface` | The app implements it: `findByGoogleId()`, `findByEmail()`, `link()`, `createAccount()`. |
| `Account\GoogleAccountUserInterface` | The app's user: `getGoogleId()`. |
| `Account\GoogleAccountLinker` | `signIn()` and `link()`: which account a Google identity belongs to. |
| Routes | `/google` sign in, `/google/link` link to the signed-in account, `/google/check` the callback. |
| `Test\FakeGoogleOAuthClient` | For app tests: `install($container)`, `$nextUser`, `completeFlow($client, $startPath)`. |
| Twig | `google_auth_enabled()` |

Signing in never moves an account to another Google identity: if the
account with that address is linked to a different Google account, sign-in
is refused. Linking refuses a Google account that is linked to someone
else, and replaces the user's own earlier one.

## Install

```sh
composer require stijnhau/google-auth-bundle
```

```php
// config/bundles.php
Stijnhau\GoogleAuthBundle\StijnhauGoogleAuthBundle::class => ['all' => true],
```

```yaml
# config/routes/stijnhau_google_auth.yaml
stijnhau_google_auth:
    resource: '@StijnhauGoogleAuthBundle/config/routes.php'
    prefix: /login          # redirect URI at Google: https://<host>/login/google/check
```

```yaml
# config/packages/stijnhau_google_auth.yaml
stijnhau_google_auth:
    client_id: '%env(GOOGLE_OAUTH_CLIENT_ID)%'          # the default; empty: off
    client_secret: '%env(GOOGLE_OAUTH_CLIENT_SECRET)%'  # the default
    firewall: main
    authenticator: form_login     # for Security::login(), when the firewall has several
    require_verified_email: true  # refuse Google accounts with an unverified address
    email_trust: verified         # or strict: gmail.com, or verified with a Workspace domain
    link_by_email: true           # false: refuse an existing account with that address instead of linking it
    login_route: app_login        # where a failed sign-in lands
    target_route: ~               # after sign-in, if the authenticator gives no response
    link_target_route: ~          # after linking; default target_route
```

The three routes must be reachable without being signed in (`PUBLIC_ACCESS`).

```php
class User implements GoogleAccountUserInterface { public function getGoogleId(): ?string { ... } }

#[AsAlias(GoogleAccountProviderInterface::class)]
final class GoogleAccounts implements GoogleAccountProviderInterface
{
    public function findByGoogleId(string $googleId): ?GoogleAccountUserInterface { ... }
    public function findByEmail(string $email): ?GoogleAccountUserInterface { ... }  // $email is lower-case
    public function link(GoogleAccountUserInterface $user, GoogleUser $googleUser, LinkReason $reason): void { ... }
    public function createAccount(GoogleUser $googleUser, ?string $trustedEmail, Request $request): GoogleAccountUserInterface { ... }
}
```

`LinkReason::EmailMatch` means sign-in matched an existing account by its
address: an app whose sign-ups don't prove the address may want to drop the
password and other credentials set up before Google did.
`LinkReason::Explicit` means the signed-in user asked for it.

To ask for more before an account exists (a username, say), `createAccount()`
throws `GoogleSignUpRequiredException` with the response to send, e.g. a
redirect to a form. The app keeps the `GoogleUser` (in the session, say),
creates the account when the form is done and signs in with `Security::login()`.

Flash messages (`error`, `success`) are translated in the
`StijnhauGoogleAuthBundle` domain (en, nl, fr); an app can override them in
its own `translations/StijnhauGoogleAuthBundle.<locale>.yaml`.

## Tests

```sh
composer install
vendor/bin/phpunit
```
