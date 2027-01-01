<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Contract;
use App\Entity\ContractStatus;
use App\Entity\Service;
use App\Entity\ServiceType;
use App\Entity\User;
use App\Service\ReportService;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Excel reports from the "Reports" page.
 */
final class ReportDownloadTest extends AppWebTestCase
{
    public static function reportTypes(): iterable
    {
        yield 'one-off services' => [ReportService::ONE_OFF_SERVICES];
        yield 'completed contract items' => [ReportService::COMPLETED_ITEMS];
        yield 'left the shelter' => [ReportService::OUTGOING];
        yield 'results of support' => [ReportService::RESULTS_OF_SUPPORT];
        yield 'support in progress' => [ReportService::ACCOMPANYING];
        yield 'aggregated' => [ReportService::AGGREGATED];
        yield 'number of clients' => [ReportService::AGGREGATED2];
    }

    #[DataProvider('reportTypes')]
    public function testReportDownloads(string $type): void
    {
        $this->createContract('Обычный комментарий');
        $this->loginAsAdmin();

        $spreadsheet = $this->downloadReport($type);

        self::assertGreaterThanOrEqual(1, $spreadsheet->getActiveSheet()->getHighestRow());
    }

    /**
     * Text typed by staff must stay text in the report: a comment starting with "="
     * must not become a formula that runs when the file is opened.
     */
    public function testUserTextIsNotWrittenAsFormula(): void
    {
        $comment = '=HYPERLINK("http://example.org","click")';
        $this->createContract($comment);
        $this->loginAsAdmin();

        $sheet = $this->downloadReport(ReportService::ACCOMPANYING)->getActiveSheet();

        $commentCell = null;
        foreach ($sheet->getRowIterator(2) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                self::assertNotSame(DataType::TYPE_FORMULA, $cell->getDataType(), \sprintf('Cell %s is a formula.', $cell->getCoordinate()));
                if ($cell->getValue() === $comment) {
                    $commentCell = $cell;
                }
            }
        }
        self::assertNotNull($commentCell, 'The contract comment is missing from the report.');
        self::assertSame(DataType::TYPE_STRING, $commentCell->getDataType());
    }

    public static function periodsEndingToday(): iterable
    {
        $today = date('d.m.Y');

        yield 'no dates' => [[]];
        yield 'today only' => [[
            'dateFrom' => $today,
            'dateTo' => $today,
            'createClientdateFrom' => $today,
            'createClientFromTo' => $today,
            'createServicedateFrom' => $today,
            'createServiceFromTo' => $today,
        ]];
    }

    /**
     * The last day of the period belongs to the report.
     *
     * @param array<string, string> $period
     */
    #[DataProvider('periodsEndingToday')]
    public function testServicesOfLastDayAreCounted(array $period): void
    {
        $this->createService(new \DateTimeImmutable('today 12:00'));
        $this->loginAsAdmin();

        $sheet = $this->downloadReport(ReportService::ONE_OFF_SERVICES, $period)->getActiveSheet();

        self::assertEquals(1, $sheet->getCell('B2')->getValue(), 'The service is missing from the report.');
        self::assertEquals(1, $sheet->getCell('C2')->getValue(), 'The client is missing from the report.');
    }

    /**
     * @param array<string, string> $period
     */
    #[DataProvider('periodsEndingToday')]
    public function testClientsOfLastDayAreCounted(array $period): void
    {
        $this->createService(new \DateTimeImmutable('today 12:00'));
        $this->loginAsAdmin();

        $sheet = $this->downloadReport(ReportService::AGGREGATED2, $period)->getActiveSheet();

        self::assertEquals(1, $sheet->getCell('A2')->getValue(), 'The client is missing from the report.');
    }

    private function createService(\DateTimeImmutable $createdAt): void
    {
        $client = $this->createClientRecord();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $service = new Service();
        $service->setClient($entityManager->find($client::class, $client->getId()));
        $service->setType($entityManager->getRepository(ServiceType::class)->findOneBy([]));
        $service->setCreatedAt($createdAt);

        $this->persist($service);
    }

    private function createContract(string $comment): void
    {
        $client = $this->createClientRecord();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $contract = new Contract();
        $contract->setClient($entityManager->find($client::class, $client->getId()));
        $contract->setStatus($entityManager->find(ContractStatus::class, ContractStatus::IN_PROCESS));
        $contract->setCreatedBy($entityManager->getRepository(User::class)->findOneBy(['username' => self::SEEDED_ADMIN_USERNAME]));
        $contract->setComment($comment);
        $contract->setNumber('T-1');
        $contract->setDateFrom(new \DateTimeImmutable('-1 month'));
        $contract->setDateTo(new \DateTimeImmutable('+1 month'));

        $this->persist($contract);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function downloadReport(string $type, array $parameters = []): Spreadsheet
    {
        // The report is written straight to php://output, not to the response body
        ob_start();
        try {
            $this->client->request('GET', '/app/report-download', ['type' => $type] + $parameters);
        } finally {
            $content = (string) ob_get_clean();
        }

        self::assertResponseIsSuccessful();
        self::assertNotSame('', $content, 'The report is empty.');

        $file = tempnam(sys_get_temp_dir(), 'mks-report');
        file_put_contents($file, $content);
        try {
            return IOFactory::load($file, 0, [IOFactory::READER_XLS]);
        } finally {
            unlink($file);
        }
    }
}
