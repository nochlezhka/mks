<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Without logging in only the login, password reset and version pages are available.
 */
final class AnonymousAccessTest extends AppWebTestCase
{
    public static function publicPages(): iterable
    {
        yield 'login' => ['/login'];
        yield 'password reset' => ['/resetting/request'];
        yield 'version' => ['/app/version'];
    }

    #[DataProvider('publicPages')]
    public function testPublicPageIsAvailable(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function protectedPages(): iterable
    {
        yield 'home' => ['/'];
        yield 'dashboard' => ['/dashboard'];
        yield 'my clients' => ['/app/my-clients'];
        yield 'my former clients' => ['/app/my-ex-clients'];
        yield 'add client' => ['/app/add-client'];
        yield 'client search' => ['/app/client/list'];
        yield 'client card' => ['/app/client/1/show'];
        yield 'my services' => ['/app/my-services'];
        yield 'profile' => ['/app/profile'];
        yield 'reports' => ['/app/report'];
        yield 'report download' => ['/app/report-download?type=one_off_services'];
        yield 'users' => ['/app/user/list'];
        yield 'certificate types' => ['/app/certificatetype/list'];
        yield 'uploaded files' => ['/app/client/1/documentfile/list'];
    }

    #[DataProvider('protectedPages')]
    public function testProtectedPageRedirectsToLogin(string $url): void
    {
        $this->assertRedirectsToLogin($url);
    }
}
