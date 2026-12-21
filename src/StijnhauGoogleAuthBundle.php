<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle;

use Stijnhau\GoogleAuthBundle\Account\GoogleAccountLinker;
use Stijnhau\GoogleAuthBundle\Account\GoogleAccountProviderInterface;
use Stijnhau\GoogleAuthBundle\Controller\GoogleAuthController;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClient;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleOAuthClientInterface;
use Stijnhau\GoogleAuthBundle\Twig\GoogleAuthExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Twig\Environment;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;

/**
 * stijnhau_google_auth:
 *     client_id: '%env(GOOGLE_OAUTH_CLIENT_ID)%'          # empty: Google sign-in is off
 *     client_secret: '%env(GOOGLE_OAUTH_CLIENT_SECRET)%'
 *     firewall: main
 *     authenticator: ~                 # passed to Security::login(); needed when the firewall has several
 *     require_verified_email: true     # refuse a Google account whose address Google hasn't verified
 *     email_trust: verified            # or strict: which addresses may match (and so link) an existing account
 *     link_by_email: true              # false: refuse, rather than link, an existing account with that address
 *     login_route: app_login           # where a failed sign-in lands
 *     target_route: ~                  # after signing in, when the authenticator gives no response; default /
 *     link_target_route: ~             # after linking (and its failures); default target_route
 *
 * The app implements Account\GoogleAccountProviderInterface.
 */
final class StijnhauGoogleAuthBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_google_auth';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('client_id')->defaultValue('%env(GOOGLE_OAUTH_CLIENT_ID)%')->end()
                ->scalarNode('client_secret')->defaultValue('%env(GOOGLE_OAUTH_CLIENT_SECRET)%')->end()
                ->scalarNode('firewall')->defaultValue('main')->cannotBeEmpty()->end()
                ->scalarNode('authenticator')->defaultNull()->end()
                ->booleanNode('require_verified_email')->defaultTrue()->end()
                ->enumNode('email_trust')
                    ->values([GoogleAccountLinker::TRUST_VERIFIED, GoogleAccountLinker::TRUST_STRICT])
                    ->defaultValue(GoogleAccountLinker::TRUST_VERIFIED)
                ->end()
                ->booleanNode('link_by_email')->defaultTrue()->end()
                ->scalarNode('login_route')->defaultValue('app_login')->cannotBeEmpty()->end()
                ->scalarNode('target_route')->defaultNull()->end()
                ->scalarNode('link_target_route')->defaultNull()->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services()->defaults()->private();

        $services->set(GoogleOAuthClient::class)
            ->args([
                $config['client_id'],
                $config['client_secret'],
                service('http_client'),
                service('logger')->nullOnInvalid(),
            ])
            ->tag('monolog.logger', ['channel' => 'security']);
        // A test swaps in Test\FakeGoogleOAuthClient before anything uses the real one.
        $services->alias(GoogleOAuthClientInterface::class, GoogleOAuthClient::class);

        $services->set(GoogleAccountLinker::class)
            ->args([service(GoogleAccountProviderInterface::class), $config['email_trust'], $config['link_by_email']])
            ->public();

        // Not autoconfigured: that would put it on an app's routing.controllers import.
        $services->set(GoogleAuthController::class)
            ->args([
                service(GoogleOAuthClientInterface::class),
                service(GoogleAccountLinker::class),
                service('security.helper'),
                service('router'),
                service('translator')->nullOnInvalid(),
                $config['firewall'],
                $config['authenticator'],
                $config['require_verified_email'],
                $config['login_route'],
                $config['target_route'],
                $config['link_target_route'],
            ])
            ->tag('controller.service_arguments');

        if (class_exists(Environment::class)) {
            $services->set(GoogleAuthExtension::class)
                // A closure: rendering a page must not build the client, or a test
                // could no longer swap in the fake after its first request.
                ->args([service_closure(GoogleOAuthClientInterface::class)])
                ->tag('twig.extension');
        }
    }
}
