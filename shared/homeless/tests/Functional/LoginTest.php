<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Security\User\Role;

/**
 * Logging in through the real login form.
 */
final class LoginTest extends AppWebTestCase
{
    private const string USERNAME = 'login-test';
    private const string PASSWORD = 'correct-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUser(self::USERNAME, self::PASSWORD, [Role::EMPLOYEE]);
    }

    public function testLoginWithValidCredentials(): void
    {
        $this->submitLoginForm(self::USERNAME, self::PASSWORD);

        self::assertResponseRedirects('http://localhost/app/my-clients');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testLoginWithWrongPassword(): void
    {
        $this->submitLoginForm(self::USERNAME, 'wrong-password');

        self::assertResponseRedirects('http://localhost/login');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"]');

        $this->assertRedirectsToLogin('/app/my-clients');
    }

    public function testLoginWithUnknownUser(): void
    {
        $this->submitLoginForm('no-such-user', self::PASSWORD);

        self::assertResponseRedirects('http://localhost/login');
        $this->assertRedirectsToLogin('/app/my-clients');
    }

    public function testLogout(): void
    {
        $this->submitLoginForm(self::USERNAME, self::PASSWORD);
        $this->client->request('GET', '/app/my-clients');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/logout');

        $this->assertRedirectsToLogin('/app/my-clients');
    }

    private function submitLoginForm(string $username, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form')->form([
            '_username' => $username,
            '_password' => $password,
        ]);
        $this->client->submit($form);
    }
}
