<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Values;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Constants\PeriodUnit;
use DateTimeImmutable;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * Length and beginning of a retention period.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Values
 */
final readonly class RetentionPeriod
{
    /** A month never has more days, so a period in days is only accepted when it is surely long enough. */
    private const int LONGEST_MONTH = 31;

    /**
     * @param int $value Number of units, at least 1.
     * @param string $unit One of the PeriodUnit constants.
     * @param string $start One of the PeriodStart constants.
     */
    public function __construct(
        public int $value,
        public string $unit = PeriodUnit::MONTHS,
        public string $start = PeriodStart::DATE,
    ) {
    }

    /** Whether the period can be used for a calculation. */
    public function isValid(): bool
    {
        return $this->value > 0
            && isset(PeriodUnit::options()[$this->unit])
            && isset(PeriodStart::options()[$this->start]);
    }

    /**
     * Returns the first day (Y-m-d) whose records are still kept. Everything before that day is due, so the last
     * day of the period always passes completely.
     */
    public function getCutoff(?DateTimeImmutable $today = null): string
    {
        $today = ($today ?? new DateTimeImmutable((string) DBDatetime::now()->getValue()))->setTime(0, 0);
        $cutoff = match ($this->unit) {
            PeriodUnit::DAYS => $today->modify(sprintf('-%d days', $this->value)),
            PeriodUnit::YEARS => self::subtractMonths($today, $this->value * 12),
            default => self::subtractMonths($today, $this->value),
        };

        return $cutoff->format($this->start === PeriodStart::YEAR_END ? 'Y-01-01' : 'Y-m-d');
    }

    /** Whether the period is surely at least as long as the given number of months. */
    public function lastsAtLeast(int $months): bool
    {
        return match ($this->unit) {
            PeriodUnit::DAYS => $this->value >= $months * self::LONGEST_MONTH,
            PeriodUnit::YEARS => $this->value * 12 >= $months,
            default => $this->value >= $months,
        };
    }

    /** Returns a readable description, e.g. "6 months". */
    public function getDescription(): string
    {
        $values = ['value' => $this->value];
        $length = match ($this->unit) {
            PeriodUnit::DAYS => _t(__CLASS__ . '.DAYS', '{value} day(s)', $values),
            PeriodUnit::YEARS => _t(__CLASS__ . '.YEARS', '{value} year(s)', $values),
            default => _t(__CLASS__ . '.MONTHS', '{value} month(s)', $values),
        };

        return $this->start === PeriodStart::YEAR_END
            ? _t(__CLASS__ . '.FROM_YEAR_END', '{length} from the end of the calendar year', ['length' => $length])
            : $length;
    }

    /** Goes back whole months. The 31st becomes the last day of a shorter month. */
    private static function subtractMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $first = $date->modify('first day of this month')->modify(sprintf('-%d months', $months));
        $day = min((int) $date->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
    }
}
