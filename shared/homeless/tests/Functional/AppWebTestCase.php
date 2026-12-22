<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\User\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base class for functional tests.
 *
 * Every test runs inside a database transaction that is rolled back afterwards
 * (dama/doctrine-test-bundle), so data created here never stays in the test database.
 * All test data is made up: never copy real client or staff data into tests.
 */
abstract class AppWebTestCase extends WebTestCase
{
    /**
     * Security context of the "main" firewall (see config/packages/security.php)
     */
    protected const string FIREWALL_CONTEXT = 'user';

    /**
     * Super admin created by the first migration
     */
    protected const string SEEDED_ADMIN_USERNAME = 'admin';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
    }

    protected function loginAsAdmin(): User
    {
        $admin = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => self::SEEDED_ADMIN_USERNAME]);
        self::assertInstanceOf(User::class, $admin, 'The admin user from the migrations is missing.');

        $this->client->loginUser($admin, self::FIREWALL_CONTEXT);

        return $admin;
    }

    protected function loginAsEmployee(): User
    {
        $employee = $this->createUser('employee', 'employee-password', [Role::EMPLOYEE]);
        $this->client->loginUser($employee, self::FIREWALL_CONTEXT);

        return $employee;
    }

    /**
     * @param list<string> $roles
     */
    protected function createUser(string $username, string $plainPassword, array $roles = []): User
    {
        $user = new User();
        $user->setUsername($username);
        $user->setEmail($username.'@example.org');
        $user->setPlainPassword($plainPassword);
        $user->setEnabled(true);
        $user->setRoles($roles);
        $user->setLastname('Тестов');
        $user->setFirstname('Тест');

        $this->persist($user);

        return $user;
    }

    /**
     * Create test data before logging in: otherwise the entity listeners try to save
     * the logged-in user as the author.
     */
    protected function createClientRecord(): Client
    {
        $client = new Client();
        $client->setLastname('Тестова');
        $client->setFirstname('Анна');
        $client->setMiddlename('Петровна');
        $client->setGender(Client::GENDER_FEMALE);
        $client->setBirthDate(new \DateTimeImmutable('1980-01-01'));
        $client->setBirthPlace('г. Тестов');

        $this->persist($client);

        return $client;
    }

    protected function persist(object $entity): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($entity);
        $entityManager->flush();

        // The application must load the entity from the database, as in real use,
        // not get the half-filled object that was just created here
        $entityManager->clear();
    }

    protected function assertRedirectsToLogin(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('http://localhost/login', null, \sprintf('%s must redirect to the login page.', $url));
    }
}
