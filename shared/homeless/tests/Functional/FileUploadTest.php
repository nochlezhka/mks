<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Certificate;
use App\Entity\CertificateType;
use App\Entity\Client;
use App\Entity\ClientField;
use App\Entity\DocumentFile;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Field\FormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Files staff attach to a client: the "Файлы" section, the client photo (a file or a camera shot)
 * and additional fields of the "file" type.
 *
 * Files go to public/uploads as in real use, because the client photo path is fixed there
 * (Client::getPhotoPath()). After each test the files it uploaded are removed, and so are
 * the folders created for them if they are left empty.
 */
final class FileUploadTest extends AppWebTestCase
{
    /**
     * A 1x1 PNG image
     */
    private const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * Folders under public/uploads that existed before the test
     *
     * @var array<string, true>
     */
    private array $foldersBeforeTest = [];

    /**
     * Files this test uploaded, found through the records the application saved
     *
     * @var list<string>
     */
    private array $uploadedByTest = [];

    private string $workDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->foldersBeforeTest = array_fill_keys($this->listUploadFolders(), true);
        $this->workDir = sys_get_temp_dir().'/mks-upload-test-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->workDir);
    }

    /**
     * Only files the test can name as its own are removed, so that files uploaded meanwhile
     * by a running application (in the Docker setup it shares public/uploads) are never touched
     */
    protected function tearDown(): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove($this->uploadedByTest);

        // Folders created for these files, if nothing else was put in them: deepest first
        $folders = array_diff($this->listUploadFolders(), array_keys($this->foldersBeforeTest));
        rsort($folders);
        foreach ($folders as $folder) {
            if (!(new \FilesystemIterator($folder))->valid()) {
                $filesystem->remove($folder);
            }
        }
        $filesystem->remove($this->workDir);

        parent::tearDown();
    }

    public function testFileIsAttachedToTheClient(): void
    {
        $client = $this->createClientRecord();
        $this->loginAsAdmin();
        $content = "%PDF-1.4\nТестовый скан, не настоящий документ\n";

        $crawler = $this->client->request('GET', \sprintf('/app/client/%d/documentfile/create', $client->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('btn_create_and_list')->form();
        $this->fieldOf($form, '[file][file]')->upload($this->makeFile('тестовый скан.pdf', $content));
        $this->fieldOf($form, '[comment]')->setValue('Тестовый комментарий к файлу');
        $this->client->submit($form);

        self::assertResponseRedirects();
        $documentFile = $this->findDocumentFile($client);
        self::assertInstanceOf(DocumentFile::class, $documentFile, 'The file was not saved.');
        self::assertSame('Тестовый комментарий к файлу', $documentFile->getComment());

        $storedPath = $this->storedPath('files/document', (string) $documentFile->getFilename());
        self::assertFileExists($storedPath);
        self::assertSame($content, file_get_contents($storedPath), 'The stored file differs from the uploaded one.');
        self::assertStringNotContainsString('тестовый скан', (string) $documentFile->getFilename(), 'The stored name must not reuse the name the file was uploaded with.');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Тестовый комментарий к файлу');

        // Changing only the comment later keeps the file
        $crawler = $this->client->request('GET', \sprintf('/app/client/%d/documentfile/%d/edit', $client->getId(), $documentFile->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('btn_update_and_list')->form();
        $this->fieldOf($form, '[comment]')->setValue('Исправленный комментарий');
        $this->client->submit($form);

        self::assertResponseRedirects();
        $edited = $this->findDocumentFile($client);
        self::assertSame('Исправленный комментарий', $edited?->getComment());
        self::assertSame($documentFile->getFilename(), $edited->getFilename());
        self::assertFileExists($storedPath);
    }

    public function testFileIsRequired(): void
    {
        $client = $this->createClientRecord();
        $this->loginAsAdmin();

        $crawler = $this->client->request('GET', \sprintf('/app/client/%d/documentfile/create', $client->getId()));
        $form = $crawler->selectButton('btn_create_and_list')->form();
        $this->fieldOf($form, '[comment]')->setValue('Комментарий без файла');
        $this->client->submit($form);

        // Sonata shows the form again with the error
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sonata-ba-field-error-messages', 'Выберите файл');
        self::assertNull($this->findDocumentFile($client), 'A file record without a file must not be saved.');
    }

    public function testClientPhotoIsUploadedAndPrintedOnCertificates(): void
    {
        $client = $this->createClientRecord();
        $certificate = $this->createCertificate($client);
        $this->loginAsAdmin();

        $form = $this->clientEditForm($client);
        $this->fieldOf($form, '[photo][file]')->upload($this->makeFile('photo.png', base64_decode(self::PNG_BASE64, true)));
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->assertClientHasStoredPhoto($client);
        $this->assertCertificateShowsThePhoto($client, $certificate);
    }

    public function testClientPhotoFromTheCameraIsSaved(): void
    {
        $client = $this->createClientRecord();
        $this->loginAsAdmin();

        // The camera widget sends the shot as a data URL in a separate "photo" field
        $form = $this->clientEditForm($client);
        $this->client->request(
            'POST',
            $form->getUri(),
            $form->getPhpValues() + ['photo' => 'data:image/png;base64,'.self::PNG_BASE64],
        );

        self::assertResponseRedirects();
        $this->assertClientHasStoredPhoto($client);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function fileFieldRequired(): iterable
    {
        yield 'optional field' => [false];
        yield 'required field' => [true];
    }

    #[DataProvider('fileFieldRequired')]
    public function testFileOfAnAdditionalFieldIsUploadedAndKeptOnTheNextSave(bool $required): void
    {
        $this->createFileField($required);
        $client = $this->createClientRecord();
        $this->loginAsAdmin();
        $content = "Тестовый файл доп. поля\n";

        $form = $this->clientEditForm($client);
        $this->fieldOf($form, '[additionalFieldtestScan]')->upload($this->makeFile('scan.txt', $content));
        $this->client->submit($form);

        self::assertResponseRedirects();
        $filename = $this->additionalFieldFilename($client, 'testScan');
        self::assertNotNull($filename, 'The file of the additional field was not saved.');
        $storedPath = $this->storedPath('files/client/field', $filename);
        self::assertFileExists($storedPath);
        self::assertSame($content, file_get_contents($storedPath));

        $this->client->request('GET', \sprintf('/app/client/%d/show', $client->getId()));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('a[href$="%s"]', $filename), 'The client card must link to the file.');

        // Saving the card again without choosing a new file must keep the old one
        $this->client->submit($this->clientEditForm($client));
        self::assertResponseRedirects();
        self::assertSame($filename, $this->additionalFieldFilename($client, 'testScan'));
    }

    public function testRequiredFileFieldCannotStayEmpty(): void
    {
        $this->createFileField(true);
        $client = $this->createClientRecord();
        $this->loginAsAdmin();

        $this->client->submit($this->clientEditForm($client));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sonata-ba-field-error-messages', 'Поле обязательное для заполнения');
        self::assertNull($this->additionalFieldFilename($client, 'testScan'));
    }

    private function createFileField(bool $required): void
    {
        $field = new ClientField();
        $field->setName('Тестовый скан');
        $field->setCode('testScan');
        $field->setType(ClientField::TYPE_FILE);
        $field->setEnabled(true);
        $field->setRequired($required);
        $this->persist($field);
    }

    private function clientEditForm(Client $client): Form
    {
        $crawler = $this->client->request('GET', \sprintf('/app/client/%d/edit', $client->getId()));
        self::assertResponseIsSuccessful();

        return $crawler->selectButton('btn_update_and_edit')->form();
    }

    /**
     * Sonata names forms with a random prefix: find a field by the end of its name
     */
    private function fieldOf(Form $form, string $nameSuffix): FormField
    {
        foreach ($form->all() as $name => $field) {
            if (str_ends_with($name, $nameSuffix)) {
                return $field;
            }
        }

        self::fail(\sprintf('The form has no field ending in %s.', $nameSuffix));
    }

    private function makeFile(string $name, string $content): string
    {
        $path = $this->workDir.'/'.$name;
        file_put_contents($path, $content);

        return $path;
    }

    private function findDocumentFile(Client $client): ?DocumentFile
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(DocumentFile::class)->findOneBy(['client' => $client->getId()]);
    }

    private function reloadClient(Client $client): Client
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $reloaded = $entityManager->find(Client::class, $client->getId());
        self::assertInstanceOf(Client::class, $reloaded);

        return $reloaded;
    }

    private function additionalFieldFilename(Client $client, string $fieldCode): ?string
    {
        return $this->reloadClient($client)->getAdditionalFieldValueObject($fieldCode)?->getFilename();
    }

    private function assertClientHasStoredPhoto(Client $client): void
    {
        $reloaded = $this->reloadClient($client);
        self::assertNotSame('', $reloaded->getPhotoName(), 'The photo was not saved.');
        $this->uploadedByTest[] = $reloaded->getPhotoPath();
        self::assertFileExists($reloaded->getPhotoPath());
        self::assertIsArray(getimagesize($reloaded->getPhotoPath()), 'The stored photo is not an image.');
    }

    /**
     * Certificates are created before login, see AppWebTestCase::createClientRecord()
     */
    private function createCertificate(Client $client): Certificate
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $certificate = new Certificate();
        $certificate->setClient($entityManager->getReference(Client::class, $client->getId()));
        // This type prints the client photo
        $certificate->setType($entityManager->getRepository(CertificateType::class)->findOneBy(['syncId' => CertificateType::HELP]));
        $certificate->setDateFrom(new \DateTimeImmutable('2026-03-05'));
        $this->persist($certificate);

        return $certificate;
    }

    private function assertCertificateShowsThePhoto(Client $client, Certificate $certificate): void
    {
        $this->client->request('GET', \sprintf('/app/client/%d/certificate/%d/download', $client->getId(), $certificate->getId()));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('data:image/png;base64,'.self::PNG_BASE64, (string) $this->client->getResponse()->getContent());
    }

    private function storedPath(string $uploadsSubdir, string $filename): string
    {
        // vich_uploader.directory_namer_subdir: the first two characters of the name
        $path = \sprintf('%s/%s/%s/%s', $this->uploadsDir(), $uploadsSubdir, substr($filename, 0, 2), $filename);
        $this->uploadedByTest[] = $path;

        return $path;
    }

    private function uploadsDir(): string
    {
        return static::getContainer()->getParameter('kernel.project_dir').'/public/uploads';
    }

    /**
     * public/uploads and every folder in it
     *
     * @return list<string>
     */
    private function listUploadFolders(): array
    {
        $uploads = $this->uploadsDir();
        if (!is_dir($uploads)) {
            return [];
        }

        $folders = [$uploads];
        foreach ((new Finder())->directories()->in($uploads) as $folder) {
            $folders[] = $folder->getPathname();
        }

        return $folders;
    }
}
