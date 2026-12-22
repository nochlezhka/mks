<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Smoke test: the main pages open for the super admin without errors.
 */
final class AdminPagesTest extends AppWebTestCase
{
    public static function pages(): iterable
    {
        // Staff pages
        yield 'my clients' => ['/app/my-clients'];
        yield 'my former clients' => ['/app/my-ex-clients'];
        yield 'add client' => ['/app/add-client'];
        yield 'client search' => ['/app/client/list'];
        yield 'new client form' => ['/app/client/create'];
        yield 'my services' => ['/app/my-services'];
        yield 'profile' => ['/app/profile'];
        yield 'reports' => ['/app/report'];
        yield 'contracts' => ['/app/contract/list'];
        yield 'services' => ['/app/service/list'];
        yield 'notes' => ['/app/note/list'];
        yield 'notices' => ['/app/notice/list'];
        yield 'documents' => ['/app/document/list'];
        yield 'generated documents' => ['/app/generateddocument/list'];
        yield 'shelter history' => ['/app/shelterhistory/list'];
        yield 'download history' => ['/app/historydownload/list'];
        yield 'resident form responses' => ['/resident_form_response/list'];

        // Settings (super admin only)
        yield 'users' => ['/app/user/list'];
        yield 'new user form' => ['/app/user/create'];
        yield 'client fields' => ['/app/clientfield/list'];
        yield 'client field options' => ['/app/clientfieldoption/list'];
        yield 'client forms' => ['/app/clientform/list'];
        yield 'client form fields' => ['/app/clientformfield/list'];
        yield 'regions' => ['/app/region/list'];
        yield 'districts' => ['/app/district/list'];
        yield 'service types' => ['/app/servicetype/list'];
        yield 'contract item types' => ['/app/contractitemtype/list'];
        yield 'generated document types' => ['/app/generateddocumenttype/list'];
        yield 'generated document start texts' => ['/app/generateddocumentstarttext/list'];
        yield 'generated document end texts' => ['/app/generateddocumentendtext/list'];
        yield 'certificate types' => ['/app/certificatetype/list'];
        yield 'new certificate type form' => ['/app/certificatetype/create'];
        yield 'menu items' => ['/app/menuitem/list'];
        yield 'positions' => ['/app/position/list'];
        yield 'shelter rooms' => ['/app/shelterroom/list'];
    }

    #[DataProvider('pages')]
    public function testPageOpens(string $url): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public function testHomeLeadsToMyClients(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/dashboard');

        $this->client->followRedirect();
        self::assertResponseRedirects('/app/my-clients');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }
}
