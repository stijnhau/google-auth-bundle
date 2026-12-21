<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stijnhau\GoogleAuthBundle\OAuth\GoogleUser;

final class GoogleUserTest extends TestCase
{
    /**
     * @return iterable<string, array{GoogleUser, bool}>
     */
    public static function emails(): iterable
    {
        yield 'gmail' => [new GoogleUser('1', 'Someone@GMail.com', false), true];
        yield 'verified workspace address' => [new GoogleUser('1', 'a@corp.example', true, hostedDomain: 'corp.example'), true];
        yield 'unverified workspace address' => [new GoogleUser('1', 'a@corp.example', false, hostedDomain: 'corp.example'), false];
        yield 'verified other address' => [new GoogleUser('1', 'a@outlook.example', true), false];
        yield 'no address' => [new GoogleUser('1', '', true, hostedDomain: 'corp.example'), false];
    }

    #[DataProvider('emails')]
    public function testOnlyTheAddressesGoogleAdvisesToTrustAreTrustworthy(GoogleUser $user, bool $trustworthy): void
    {
        self::assertSame($trustworthy, $user->isEmailTrustworthy());
    }
}
