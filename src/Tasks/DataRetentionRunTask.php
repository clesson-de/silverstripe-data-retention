<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tasks;

use Clesson\Silverstripe\DataRetention\Constants\RunStatus;
use Clesson\Silverstripe\DataRetention\Services\PreviewService;
use Clesson\Silverstripe\DataRetention\Services\RetentionRecords;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Services\RetentionRunner;
use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use SilverStripe\Dev\BuildTask;
use SilverStripe\PolyExecution\PolyOutput;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Deletes all records whose retention period has expired. Meant to run once a day.
 *
 * Usage: sake tasks:data-retention-run [--dry-run]
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Tasks
 */
class DataRetentionRunTask extends BuildTask
{
    /** Option that only counts. */
    private const string DRY_RUN = 'dry-run';

    protected static string $commandName = 'data-retention-run';

    protected string $title = 'Delete expired data';

    protected static string $description = 'Deletes the records whose retention period has expired.';

    /**
     * Email of the member whose permissions apply, see canDelete() of the records.
     *
     * @config
     */
    private static ?string $cli_user_email = null;

    /** Live websites start deletions on the server only, never by opening an address. */
    private static bool $can_run_in_browser = false;

    /**
     * Returns the options of the command.
     *
     * @return InputOption[]
     */
    public function getOptions(): array
    {
        return [new InputOption(self::DRY_RUN, null, InputOption::VALUE_NONE, 'Only count the due records of all rules.')];
    }

    /** Runs as the configured member and restores the previous one. */
    protected function execute(InputInterface $input, PolyOutput $output): int
    {
        $email = (string) static::config()->get('cli_user_email');
        $member = $email === '' ? null : Member::get()->find('Email', $email);
        if (!$member) {
            $output->writeln('<error>' . _t(
                __CLASS__ . '.NO_MEMBER',
                'Please set cli_user_email of this task to the email address of a member.'
            ) . '</error>');

            return Command::FAILURE;
        }
        $previous = Security::getCurrentUser();
        Security::setCurrentUser($member);
        try {
            // The scheduler passes on its own input, which does not know the option.
            $isDryRun = $input->hasOption(self::DRY_RUN) && $input->getOption(self::DRY_RUN);

            return $isDryRun ? $this->preview($output) : $this->delete($output);
        } finally {
            Security::setCurrentUser($previous);
        }
    }

    /** Deletes the due records and reports the numbers. */
    private function delete(PolyOutput $output): int
    {
        $logs = RetentionRunner::create()->run();
        if ($logs === null) {
            $output->writeln(_t(__CLASS__ . '.LOCKED', 'Another run is still active.'));

            return Command::SUCCESS;
        }
        if ($logs === []) {
            $output->writeln(_t(__CLASS__ . '.NO_JOBS', 'There are no active retention periods.'));
        }
        $result = Command::SUCCESS;
        foreach ($logs as $log) {
            $output->writeln($log->getSummary());
            $result = in_array($log->Status, RunStatus::PROBLEMS, true) ? Command::FAILURE : $result;
        }

        return $result;
    }

    /** Counts the due records of all rules and forms, also of rules that are switched off. */
    private function preview(PolyOutput $output): int
    {
        $output->writeln(_t(__CLASS__ . '.DRY_RUN', 'Test run, nothing is deleted.'));
        foreach (RetentionRecords::singleton()->getJobs(false) as $job) {
            $output->writeln($this->describe($job));
        }

        return Command::SUCCESS;
    }

    /** Returns one line for a job. */
    private function describe(RetentionJob $job): string
    {
        $title = RetentionRegistry::singleton()->getTargetLabel($job->recordClass, $job->dateField)
            . ($job->scope === '' ? '' : ' (' . $job->scope . ')');
        $problem = RetentionRecords::singleton()->getProblem($job);
        if ($problem !== null) {
            return $title . ': ' . $problem;
        }
        $preview = PreviewService::singleton()->preview($job);

        return _t(
            __CLASS__ . '.PREVIEW',
            '{title}: {due} of {covered} records are due, before {date}.',
            ['title' => $title, 'due' => $preview->due, 'covered' => $preview->covered, 'date' => $preview->cutoff]
        );
    }
}
