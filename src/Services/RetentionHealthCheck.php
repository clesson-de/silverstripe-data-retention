<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use Clesson\Silverstripe\DataRetention\Models\RetentionLog;
use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\Hints\Constants\HintType;
use Clesson\Silverstripe\Hints\Forms\HintField;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * Finds out whether the daily run takes place and needs attention.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class RetentionHealthCheck
{
    use Configurable;
    use Injectable;

    /**
     * Hours without a run after which the CMS shows a warning.
     *
     * @config
     */
    private static int $max_age_hours = 48;

    /**
     * Returns the hints for the CMS.
     *
     * @return HintField[]
     */
    public function getHints(): array
    {
        $hints = [];
        if ($this->isRunMissing()) {
            $hints[] = $this->createHint('NoRunHint', _t(__CLASS__ . '.NO_RUN', 'No data was deleted recently'), _t(
                __CLASS__ . '.NO_RUN_TEXT',
                'There are active retention periods, but there has been no run in the last {hours} hours. Please check the scheduled job.',
                ['hours' => (int) static::config()->get('max_age_hours')]
            ));
        }
        if (RetentionRule::get()->filter(['Active' => false, 'PausedAt:not' => null])->exists()) {
            $hints[] = $this->createHint('PausedHint', _t(__CLASS__ . '.PAUSED', 'A rule was paused'), _t(
                __CLASS__ . '.PAUSED_TEXT',
                'More records were due than expected, or the settings no longer match the last test run. '
                    . 'Please test the rule again and switch it on.'
            ));
        }

        return $hints;
    }

    /** Whether something should have been deleted, but no run took place for too long. */
    public function isRunMissing(): bool
    {
        $seconds = (int) static::config()->get('max_age_hours') * 3600;
        $limit = date('Y-m-d H:i:s', DBDatetime::now()->getTimestamp() - $seconds);
        if (RetentionLog::get()->filter('StartedAt:GreaterThan', $limit)->exists()) {
            return false;
        }
        foreach (RetentionRecords::singleton()->getJobs() as $job) {
            if ($job->rule === null || $job->rule->ApprovedAt < $limit) {
                return true;
            }
        }

        return false;
    }

    /** Creates a warning. */
    private function createHint(string $name, string $title, string $text): HintField
    {
        return HintField::create($name, $title, '<p>' . Convert::raw2xml($text) . '</p>')->setType(HintType::WARNING);
    }
}
