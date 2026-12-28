<?php

namespace App\Folders;

use InvalidArgumentException;

/**
 * How a folder comparison reads, pairs and judges. The defaults are those of a new comparison.
 */
readonly class Settings
{
    /**
     * @param  int  $timeTolerance  Seconds two times may differ and still be equal, from 0 to 32767.
     * @param  bool  $ignoreDaylightSaving  Also takes times exactly one hour apart as equal.
     * @param  bool  $ignoreTimezones  Also takes times a whole number of hours apart, under a day, as equal.
     * @param  bool  $ignoreExtensions  Pairs files left over whose names agree without their extension.
     * @param  bool  $overrideQuickTests  Lets matching contents outrank a difference in size or time.
     * @param  bool  $ignoreUnimportant  Takes a pair with only unimportant differences as the same.
     * @param  bool  $scanInBackground  Reads every subfolder without waiting for it to be opened.
     * @param  bool  $scanTopLevelOrphans  Includes top-level folders that are on one side only in that.
     */
    public function __construct(
        public bool $compareSizes = true,
        public bool $compareTimes = true,
        public int $timeTolerance = 2,
        public bool $ignoreDaylightSaving = false,
        public bool $ignoreTimezones = false,
        public bool $compareNameCase = false,
        public bool $ignoreExtensions = false,
        public bool $overrideQuickTests = true,
        public bool $ignoreUnimportant = false,
        public bool $scanInBackground = true,
        public bool $scanTopLevelOrphans = false,
        public bool $followLinks = false,
    ) {
        if ($timeTolerance < 0 || $timeTolerance > 32767) {
            throw new InvalidArgumentException("The time tolerance must be from 0 to 32767 seconds, not {$timeTolerance}.");
        }
    }

    /**
     * A copy with the named settings changed.
     */
    public function with(bool|int ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    /**
     * Whether a comparison made with these settings holds the same rows under the others.
     */
    public function readsAndPairsLike(self $other): bool
    {
        return $this->followLinks === $other->followLinks
            && $this->ignoreExtensions === $other->ignoreExtensions
            && $this->scanInBackground === $other->scanInBackground
            && $this->scanTopLevelOrphans === $other->scanTopLevelOrphans;
    }
}
