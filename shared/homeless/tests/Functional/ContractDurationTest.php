<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Contract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Contract duration in months: the lists mark contracts as short, medium or long term by it.
 */
final class ContractDurationTest extends TestCase
{
    public static function durations(): iterable
    {
        yield 'less than a month' => ['2026-01-01', '2026-01-20', 0];
        yield 'six months' => ['2026-01-01', '2026-07-01', 6];
        yield 'eleven months, next year' => ['2026-03-01', '2027-02-01', 11];
        yield 'exactly one year' => ['2026-01-01', '2027-01-01', 12];
        yield 'two years and a half' => ['2026-01-01', '2028-07-01', 30];
        yield 'no end date' => ['2026-01-01', null, null];
    }

    #[DataProvider('durations')]
    public function testDurationInMonths(string $dateFrom, ?string $dateTo, ?int $expected): void
    {
        $contract = new Contract();
        $contract->setDateFrom(new \DateTimeImmutable($dateFrom));
        $contract->setDateTo($dateTo === null ? null : new \DateTimeImmutable($dateTo));

        self::assertSame($expected, $contract->getDuration());
    }
}
