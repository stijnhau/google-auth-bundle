<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests\App;

use Stijnhau\GoogleAuthBundle\Account\GoogleAccountProviderInterface;
use Stijnhau\GoogleAuthBundle\StijnhauGoogleAuthBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new StijnhauGoogleAuthBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_google_auth_bundle_tests/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_google_auth_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['id' => Users::class]],
            'firewalls' => ['main' => [
                'lazy' => true,
                'provider' => 'users',
                'user_checker' => Users::class,
                'form_login' => ['login_path' => 'app_login', 'check_path' => 'app_login', 'default_target_path' => 'home'],
                'logout' => ['path' => 'app_logout'],
            ]],
        ]);
        $container->extension('twig', []);
        $container->extension('stijnhau_google_auth', [
            'client_id' => 'test-client',
            'client_secret' => 'test-secret',
            'authenticator' => 'form_login',
            'link_target_route' => 'profile',
        ]);
        $services = $container->services();
        $services->set(Users::class)->public();
        $services->alias(GoogleAccountProviderInterface::class, Users::class);
        $services->set(PageController::class)->autowire()->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@StijnhauGoogleAuthBundle/config/routes.php')->prefix('/login');
        $routes->add('app_login', '/login')->controller([PageController::class, 'page'])->defaults(['page' => 'login']);
        $routes->add('app_logout', '/logout');
        $routes->add('home', '/home')->controller([PageController::class, 'page'])->defaults(['page' => 'home']);
        $routes->add('profile', '/profile')->controller([PageController::class, 'page'])->defaults(['page' => 'profile']);
    }
}
