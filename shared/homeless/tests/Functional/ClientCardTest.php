<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The client card and its sections open for a client created in the test.
 */
final class ClientCardTest extends AppWebTestCase
{
    public static function clientPages(): iterable
    {
        yield 'card' => ['show'];
        yield 'edit form' => ['edit'];
        yield 'documents' => ['document/list'];
        yield 'new document' => ['document/create'];
        yield 'files' => ['documentfile/list'];
        yield 'upload file' => ['documentfile/create'];
        yield 'contracts' => ['contract/list'];
        yield 'new contract' => ['contract/create'];
        yield 'services' => ['service/list'];
        yield 'new service' => ['service/create'];
        yield 'notes' => ['note/list'];
        yield 'new note' => ['note/create'];
        yield 'notices' => ['notice/list'];
        yield 'new notice' => ['notice/create'];
        yield 'shelter history' => ['shelterhistory/list'];
        yield 'new shelter history' => ['shelterhistory/create'];
        yield 'certificates' => ['certificate/list'];
        yield 'new certificate' => ['certificate/create'];
        yield 'generated documents' => ['generateddocument/list'];
        yield 'new generated document' => ['generateddocument/create'];
        yield 'download history' => ['historydownload/list'];
        yield 'resident form responses' => ['resident_form_response/list'];
    }

    #[DataProvider('clientPages')]
    public function testAdminCanOpenClientPage(string $page): void
    {
        $client = $this->createClientRecord();
        $this->loginAsAdmin();

        $this->client->request('GET', \sprintf('/app/client/%d/%s', $client->getId(), $page));

        self::assertResponseIsSuccessful();
    }

    public function testCardShowsClientName(): void
    {
        $client = $this->createClientRecord();
        $this->loginAsAdmin();

        $this->client->request('GET', \sprintf('/app/client/%d/show', $client->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Тестова');
    }

    public function testEmployeeCanOpenClientCard(): void
    {
        $client = $this->createClientRecord();
        $this->loginAsEmployee();

        $this->client->request('GET', \sprintf('/app/client/%d/show', $client->getId()));

        self::assertResponseIsSuccessful();
    }

    public function testUnknownClientIsNotFound(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/app/client/999999/show');

        self::assertResponseStatusCodeSame(404);
    }
}
