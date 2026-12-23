<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Certificate;
use App\Entity\CertificateType;
use App\Entity\Client;
use App\Entity\Document;
use App\Entity\DocumentType;
use App\Entity\HistoryDownload;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The document put into a certificate comes from the download link (?document=<id>)
 * and is saved on the certificate, so it must belong to the certificate's client.
 *
 * Both cases are refused before the Word file is made, so LibreOffice is not needed.
 */
final class CertificateDocumentTest extends AppWebTestCase
{
    public function testDocumentOfAnotherClientIsRefused(): void
    {
        $client = $this->createClientRecord();
        $ownDocument = $this->createRegistrationDocument($client, '000001');
        $certificate = $this->createCertificate($client, $ownDocument);
        $otherClient = $this->createClientRecord();
        $foreignDocument = $this->createRegistrationDocument($otherClient, '000002');
        $this->loginAsAdmin();

        $this->requestDownload($client, $certificate, ['document' => $foreignDocument->getId(), 'city' => 'Чужоград']);

        self::assertResponseStatusCodeSame(404);
        $this->assertCertificateUnchanged($certificate, $ownDocument);
    }

    public function testMissingDocumentIsRefused(): void
    {
        $client = $this->createClientRecord();
        $ownDocument = $this->createRegistrationDocument($client, '000001');
        $certificate = $this->createCertificate($client, $ownDocument);
        $this->loginAsAdmin();

        $this->requestDownload($client, $certificate, ['document' => 999999999, 'city' => 'Чужоград']);

        self::assertResponseStatusCodeSame(404);
        $this->assertCertificateUnchanged($certificate, $ownDocument);
    }

    /**
     * @param array<string, int|string> $query
     */
    private function requestDownload(Client $client, Certificate $certificate, array $query): void
    {
        $this->client->request('GET', \sprintf('/app/client/%d/certificate/%d/download', $client->getId(), $certificate->getId()), $query);
    }

    private function assertCertificateUnchanged(Certificate $certificate, Document $ownDocument): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $stored = $entityManager->find(Certificate::class, $certificate->getId());
        self::assertInstanceOf(Certificate::class, $stored);
        self::assertSame($ownDocument->getId(), $stored->getDocument()?->getId(), 'The certificate must keep its own document.');
        self::assertSame('Тестоград', $stored->getCity(), 'The certificate must keep its city.');
        self::assertSame(0, $entityManager->getRepository(HistoryDownload::class)->count(['certificateType' => $stored->getType()]), 'A refused download must not be recorded.');
    }

    private function createCertificate(Client $client, Document $document): Certificate
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $type = $entityManager->getRepository(CertificateType::class)->findOneBy(['syncId' => CertificateType::REGISTRATION]);
        self::assertInstanceOf(CertificateType::class, $type, 'The registration certificate type from the migrations is missing.');

        $certificate = new Certificate();
        $certificate->setClient($entityManager->getReference(Client::class, $client->getId()));
        $certificate->setType($type);
        $certificate->setDocument($entityManager->getReference(Document::class, $document->getId()));
        $certificate->setDateFrom(new \DateTimeImmutable('2026-03-05'));
        $certificate->setDateTo(new \DateTimeImmutable('2027-03-05'));
        $certificate->setCity('Тестоград');
        $this->persist($certificate);

        return $certificate;
    }

    private function createRegistrationDocument(Client $client, string $number): Document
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
        $document->setNumber($number);
        $document->setDate(new \DateTimeImmutable('2020-02-03'));
        $this->persist($document);

        return $document;
    }
}
