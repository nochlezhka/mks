<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Certificate;
use App\Entity\CertificateType;
use App\Entity\Client;
use App\Entity\Contract;
use App\Entity\ContractStatus;
use App\Entity\Document;
use App\Entity\DocumentType;
use App\Entity\GeneratedDocument;
use App\Entity\GeneratedDocumentType;
use App\Entity\HistoryDownload;
use App\Entity\User;
use App\Repository\HistoryDownloadRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Word downloads of certificates, service plans (contracts) and generated documents.
 *
 * In the test environment the "Word file" is the HTML that would be given to LibreOffice
 * (see tests/Double/HtmlPassThroughDocxConverter.php), so these tests check what goes
 * into the document. LibreOfficeDocxConverterTest checks the conversion itself.
 */
final class DocumentDownloadTest extends AppWebTestCase
{
    /**
     * Certificate types created by the migrations
     *
     * @return iterable<string, array{int}>
     */
    public static function certificateTypes(): iterable
    {
        yield 'registration' => [CertificateType::REGISTRATION];
        yield 'sanitation' => [CertificateType::SANITATION];
        yield 'travel' => [CertificateType::TRAVEL];
        yield 'dispensary' => [CertificateType::DISPENSARY];
        yield 'help' => [CertificateType::HELP];
        yield 'employment' => [CertificateType::EMPLOYMENT];
    }

    #[DataProvider('certificateTypes')]
    public function testEveryCertificateTypeDownloads(int $typeSyncId): void
    {
        $author = $this->createUser('certificate-author', 'certificate-author-password');
        $client = $this->createClientRecord();
        $certificate = $this->createCertificate($client, $typeSyncId, $author);
        $admin = $this->loginAsAdmin();

        $html = $this->download('certificate', $client, $certificate->getId());

        self::assertStringContainsString('Тестова Анна Петровна', $html, 'The certificate must name the client.');
        self::assertStringContainsString('№ '.$certificate->getId(), $this->normalizeSpaces($html));
        // The organisation details come from the environment (phpunit.dist.xml)
        self::assertStringNotContainsString('{{', $html, 'A template placeholder was left unrendered.');

        $history = static::getContainer()->get(HistoryDownloadRepository::class)->findBy(['client' => $client->getId()]);
        self::assertCount(1, $history, 'Every certificate download must be written to the download history.');
        self::assertInstanceOf(HistoryDownload::class, $history[0]);
        self::assertSame($admin->getId(), $history[0]->getUser()->getId());
        self::assertSame($typeSyncId, $history[0]->getCertificateType()->getSyncId());
    }

    public function testCertificateShowsItsAuthorAndDates(): void
    {
        $author = $this->createUser('certificate-author', 'certificate-author-password');
        $client = $this->createClientRecord();
        $certificate = $this->createCertificate($client, CertificateType::HELP, $author);
        $this->loginAsAdmin();

        $html = $this->normalizeSpaces($this->download('certificate', $client, $certificate->getId()));

        self::assertStringContainsString('Тестов Тест', $html, 'The certificate must name the employee who issued it.');
        self::assertStringContainsString('01 . 01 . 1980', $html, 'The certificate must show the birth date of the client.');
    }

    public function testTravelCertificateUsesTheCityFromTheDownloadLink(): void
    {
        $client = $this->createClientRecord();
        $certificate = $this->createCertificate($client, CertificateType::TRAVEL);
        $this->loginAsAdmin();

        // The stored city is Тестоград: the one from the link must win
        $html = $this->download('certificate', $client, $certificate->getId(), ['city' => 'Новотестовск']);

        self::assertStringContainsString('Новотестовск', $html);
        self::assertStringNotContainsString('Тестоград', $html);
    }

    public function testRegistrationCertificateNamesTheDocumentFromTheDownloadLink(): void
    {
        $client = $this->createClientRecord();
        $document = $this->createRegistrationDocument($client);
        $certificate = $this->createCertificate($client, CertificateType::REGISTRATION);
        $this->loginAsAdmin();

        $html = $this->download('certificate', $client, $certificate->getId(), ['document' => $document->getId()]);

        self::assertStringContainsString('Тестовый паспорт 0000 000001 03.02.2020', $html, 'The certificate must name the document it is based on.');
    }

    public function testRegistrationCertificateDownloadsWhenTheDocumentHasNoIssueDate(): void
    {
        $client = $this->createClientRecord();
        // The form requires the date, but older records in the database may have none
        $document = $this->createRegistrationDocument($client, null);
        $certificate = $this->createCertificate($client, CertificateType::REGISTRATION);
        $this->loginAsAdmin();

        $html = $this->download('certificate', $client, $certificate->getId(), ['document' => $document->getId()]);

        self::assertStringContainsString('Тестовый паспорт 0000 000001', $html);
    }

    public function testContractDownloads(): void
    {
        $client = $this->createClientRecord();
        $contract = $this->createContract($client);
        $admin = $this->loginAsAdmin();

        $html = $this->download('contract', $client, $contract->getId());

        self::assertStringContainsString('Тестова Анна Петровна', $html, 'The service plan must name the client.');
        self::assertStringContainsString($admin->getFullname(), $html, 'The service plan must name the employee who downloads it.');
        self::assertStringContainsString('01.01.1980', $html);
    }

    public function testGeneratedDocumentDownloads(): void
    {
        $client = $this->createClientRecord();
        $document = $this->createGeneratedDocument($client);
        $this->loginAsAdmin();

        $html = $this->download('generateddocument', $client, $document->getId());

        self::assertStringContainsString('ТЕСТ-42', $html);
        self::assertStringContainsString('В тестовую организацию', $html);
        self::assertStringContainsString('Текст тестового документа', $html);
        self::assertStringContainsString('Тестовая подпись', $html);
    }

    public function testDownloadOfAMissingCertificateIsNotFound(): void
    {
        $client = $this->createClientRecord();
        $this->loginAsAdmin();

        $this->client->request('GET', \sprintf('/app/client/%d/certificate/%d/download', $client->getId(), 999999));

        self::assertResponseStatusCodeSame(404);
    }

    public function testDownloadsRequireLogin(): void
    {
        $client = $this->createClientRecord();
        $certificate = $this->createCertificate($client, CertificateType::HELP);
        $contract = $this->createContract($client);
        $document = $this->createGeneratedDocument($client);

        $this->assertRedirectsToLogin(\sprintf('/app/client/%d/certificate/%d/download', $client->getId(), $certificate->getId()));
        $this->assertRedirectsToLogin(\sprintf('/app/client/%d/contract/%d/download', $client->getId(), $contract->getId()));
        $this->assertRedirectsToLogin(\sprintf('/app/client/%d/generateddocument/%d/download', $client->getId(), $document->getId()));
    }

    /**
     * @param array<string, int|string> $query
     */
    private function download(string $childAdmin, Client $client, ?int $id, array $query = []): string
    {
        $url = \sprintf('/app/client/%d/%s/%d/download', $client->getId(), $childAdmin, $id);
        $this->client->request('GET', $url, $query);

        self::assertResponseIsSuccessful(\sprintf('%s did not download.', $url));
        self::assertResponseHeaderSame('Content-Type', 'application/doc');
        self::assertMatchesRegularExpression(
            '/^attachment; filename="[a-z-]+-'.$id.'\.docx"$/',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );

        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * Templates are laid out over several lines: compare text with single spaces
     */
    private function normalizeSpaces(string $html): string
    {
        return (string) preg_replace('/\s+/u', ' ', strip_tags($html));
    }

    private function createCertificate(Client $client, int $typeSyncId, ?User $author = null): Certificate
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $type = $entityManager->getRepository(CertificateType::class)->findOneBy(['syncId' => $typeSyncId]);
        self::assertInstanceOf(CertificateType::class, $type, \sprintf('Certificate type %d from the migrations is missing.', $typeSyncId));

        $certificate = new Certificate();
        $certificate->setClient($entityManager->getReference(Client::class, $client->getId()));
        $certificate->setType($type);
        $certificate->setDateFrom(new \DateTimeImmutable('2026-03-05'));
        $certificate->setDateTo(new \DateTimeImmutable('2027-03-05'));
        $certificate->setCity('Тестоград');
        if ($author instanceof User) {
            $certificate->setCreatedBy($entityManager->getReference(User::class, $author->getId()));
        }

        $this->persist($certificate);

        return $certificate;
    }

    private function createRegistrationDocument(Client $client, ?\DateTimeImmutable $issuedOn = new \DateTimeImmutable('2020-02-03')): Document
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $type = new DocumentType();
        $type->setName('Тестовый паспорт');
        $type->setType(DocumentType::TYPE_REGISTRATION);
        $entityManager->persist($type);

        $document = new Document();
        $document->setClient($entityManager->getReference(Client::class, $client->getId()));
        $document->setType($type);
        $document->setNumberPrefix('0000');
        $document->setNumber('000001');
        $document->setDate($issuedOn);
        $this->persist($document);

        return $document;
    }

    private function createContract(Client $client): Contract
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $contract = new Contract();
        $contract->setClient($entityManager->getReference(Client::class, $client->getId()));
        $contract->setStatus($entityManager->getRepository(ContractStatus::class)->findOneBy([]));
        $contract->setNumber('ТЕСТ-1');
        $contract->setDateFrom(new \DateTimeImmutable('2026-03-05'));
        $this->persist($contract);

        return $contract;
    }

    private function createGeneratedDocument(Client $client): GeneratedDocument
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $document = new GeneratedDocument();
        $document->setClient($entityManager->getReference(Client::class, $client->getId()));
        $document->setType($entityManager->getRepository(GeneratedDocumentType::class)->findOneBy([]));
        $document->setNumber('ТЕСТ-42');
        $document->setWhom('В тестовую организацию');
        $document->setText('Текст тестового документа');
        $document->setSignature('Тестовая подпись');
        $this->persist($document);

        return $document;
    }
}
