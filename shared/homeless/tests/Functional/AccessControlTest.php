<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An ordinary employee works with clients, but cannot open the settings,
 * which are reserved for the super admin.
 */
final class AccessControlTest extends AppWebTestCase
{
    public static function employeePages(): iterable
    {
        yield 'my clients' => ['/app/my-clients'];
        yield 'add client' => ['/app/add-client'];
        yield 'client search' => ['/app/client/list'];
        yield 'my services' => ['/app/my-services'];
        yield 'profile' => ['/app/profile'];
    }

    #[DataProvider('employeePages')]
    public function testEmployeeCanOpenWorkPages(string $url): void
    {
        $this->loginAsEmployee();

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function settingsPages(): iterable
    {
        yield 'certificate types' => ['/app/certificatetype/list'];
        yield 'new certificate type' => ['/app/certificatetype/create'];
        yield 'client fields' => ['/app/clientfield/list'];
        yield 'client forms' => ['/app/clientform/list'];
        yield 'regions' => ['/app/region/list'];
        yield 'service types' => ['/app/servicetype/list'];
        yield 'contract item types' => ['/app/contractitemtype/list'];
        yield 'generated document types' => ['/app/generateddocumenttype/list'];
        yield 'menu items' => ['/app/menuitem/list'];
        yield 'positions' => ['/app/position/list'];
        yield 'shelter rooms' => ['/app/shelterroom/list'];
    }

    #[DataProvider('settingsPages')]
    public function testEmployeeCannotOpenSettings(string $url): void
    {
        $this->loginAsEmployee();

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(403);
    }
}
