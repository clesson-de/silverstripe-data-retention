<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/** Holds single records back, as a website would in a legal dispute. */
class HoldExtension extends Extension implements TestOnly
{
    protected function updateCanPurge(bool &$allowed): void
    {
        if ($this->getOwner()->Title === Note::HELD) {
            $allowed = false;
        }
    }
}
