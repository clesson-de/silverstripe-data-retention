<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Constants\PeriodUnit;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Dev\SapphireTest;

/** Checks the calculation of the first day that is still kept. */
class RetentionPeriodTest extends SapphireTest
{
    public static function provideCutoffs(): array
    {
        return [
            'days' => [90, PeriodUnit::DAYS, PeriodStart::DATE, '2026-12-20', '2026-09-21'],
            'months' => [6, PeriodUnit::MONTHS, PeriodStart::DATE, '2026-12-20', '2026-06-20'],
            'years' => [3, PeriodUnit::YEARS, PeriodStart::DATE, '2026-12-20', '2023-12-20'],
            '31st to a shorter month' => [1, PeriodUnit::MONTHS, PeriodStart::DATE, '2026-03-31', '2026-02-28'],
            '31st to a leap year' => [1, PeriodUnit::MONTHS, PeriodStart::DATE, '2028-03-31', '2028-02-29'],
            'leap day' => [1, PeriodUnit::YEARS, PeriodStart::DATE, '2028-02-29', '2027-02-28'],
            'across the year' => [14, PeriodUnit::MONTHS, PeriodStart::DATE, '2026-01-15', '2024-11-15'],
            'year end, last day' => [3, PeriodUnit::YEARS, PeriodStart::YEAR_END, '2025-12-31', '2022-01-01'],
            'year end, first day' => [3, PeriodUnit::YEARS, PeriodStart::YEAR_END, '2026-01-01', '2023-01-01'],
        ];
    }

    #[DataProvider('provideCutoffs')]
    public function testCutoff(int $value, string $unit, string $start, string $today, string $expected): void
    {
        $period = new RetentionPeriod($value, $unit, $start);
        $this->assertSame($expected, $period->getCutoff(new DateTimeImmutable($today . ' 23:59:59')));
    }

    public function testNoRecordIsEverDueTooEarly(): void
    {
        foreach ([1, 2, 6, 12] as $months) {
            for ($today = new DateTimeImmutable('2027-01-01'); $today->format('Y') < '2029'; $today = $today->modify('+1 day')) {
                $newestDue = (new DateTimeImmutable((new RetentionPeriod($months))->getCutoff($today)))->modify('-1 day');
                $target = $newestDue->modify('first day of this month')->modify('+' . $months . ' months');
                $day = min((int) $newestDue->format('j'), (int) $target->format('t'));
                $this->assertLessThan($today, $target->setDate((int) $target->format('Y'), (int) $target->format('n'), $day));
            }
        }
    }

    public function testMinimum(): void
    {
        $this->assertTrue((new RetentionPeriod(1, PeriodUnit::YEARS))->lastsAtLeast(12));
        $this->assertFalse((new RetentionPeriod(11))->lastsAtLeast(12));
        $this->assertFalse((new RetentionPeriod(30, PeriodUnit::DAYS))->lastsAtLeast(1));
        $this->assertTrue((new RetentionPeriod(31, PeriodUnit::DAYS))->lastsAtLeast(1));
    }

    public function testInvalid(): void
    {
        $this->assertFalse((new RetentionPeriod(0))->isValid());
        $this->assertFalse((new RetentionPeriod(-1))->isValid());
        $this->assertFalse((new RetentionPeriod(1, 'weeks'))->isValid());
    }
}
