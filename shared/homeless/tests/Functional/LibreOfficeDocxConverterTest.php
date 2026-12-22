<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Certificate;
use App\Entity\CertificateType;
use App\Entity\Client;
use App\Service\LibreOfficeDocxConverter;
use App\Service\RenderService;
use Doctrine\ORM\EntityManagerInterface;
use Mnvx\Lowrapper\Converter;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The real HTML -> Word conversion, which the other tests replace with HtmlPassThroughDocxConverter.
 *
 * Needs LibreOffice: without it the test is skipped, unless MKS_TEST_REQUIRE_LIBREOFFICE=1
 * (set in CI), which turns the skip into a failure.
 */
final class LibreOfficeDocxConverterTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if ((new ExecutableFinder())->find(Converter::BINARY_DEFAULT) !== null) {
            return;
        }

        $message = \sprintf('"%s" is not installed, so the Word conversion is not checked.', Converter::BINARY_DEFAULT);
        if (getenv('MKS_TEST_REQUIRE_LIBREOFFICE') === '1') {
            self::fail($message);
        }
        self::markTestSkipped($message);
    }

    public function testCertificateBecomesAWordDocument(): void
    {
        $client = $this->createClientRecord();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $certificate = new Certificate();
        $certificate->setClient($entityManager->getReference(Client::class, $client->getId()));
        $certificate->setType($entityManager->getRepository(CertificateType::class)->findOneBy(['syncId' => CertificateType::HELP]));
        $certificate->setDateFrom(new \DateTimeImmutable('2026-03-05'));
        $this->persist($certificate);

        $certificate = $entityManager->find(Certificate::class, $certificate->getId());
        $html = static::getContainer()->get(RenderService::class)->renderCertificate($certificate, $certificate->getClient());
        self::assertIsString($html);

        $docx = (new LibreOfficeDocxConverter())->convert($html);

        $text = $this->documentText($docx);
        self::assertStringContainsString('Тестова Анна Петровна', $text);
        self::assertStringContainsString((string) $certificate->getId(), $text);
    }

    /**
     * Text of word/document.xml in a DOCX file
     */
    private function documentText(string $docx): string
    {
        self::assertStringStartsWith("PK\x03\x04", $docx, 'A DOCX file is a ZIP archive.');

        $path = tempnam(sys_get_temp_dir(), 'mks-docx-');
        try {
            file_put_contents($path, $docx);
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($path), 'The DOCX file does not open.');
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($path);
        }

        self::assertIsString($xml, 'The DOCX file has no word/document.xml.');

        // Words of one line may be split across several runs: join them before searching
        return (string) preg_replace('/\s+/u', ' ', strip_tags(str_replace('</w:p>', ' </w:p>', $xml)));
    }
}
