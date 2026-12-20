<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use SilverStripe\Control\Director;

/**
 * Keeps two runs on the same server from working at the same time.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
final class RunLock
{
    /**
     * @param resource $handle Open lock file.
     */
    private function __construct(private $handle)
    {
    }

    /** Returns the lock, or null when another run holds it. */
    public static function acquire(): ?self
    {
        $handle = fopen(sys_get_temp_dir() . '/silverstripe-data-retention-' . md5(Director::baseFolder()) . '.lock', 'c');
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return new self($handle);
    }

    /** Lets the next run start. The system does the same when the process ends. */
    public function release(): void
    {
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
    }
}
