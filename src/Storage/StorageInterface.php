<?php

declare(strict_types=1);

namespace Quietcount\Storage;

use Quietcount\PageStats;

/**
 * Where the counters live.
 *
 * Days are passed as Y-m-d strings, which sort and compare correctly as
 * plain strings. Implementations must be safe under concurrent requests:
 * increments must be atomic, and markSeen() must return true for only one
 * of two simultaneous calls with the same fingerprint.
 */
interface StorageInterface
{
    /**
     * Adds one view to the page for the day, and one visitor if $unique.
     */
    public function increment(string $key, string $day, bool $unique): void;

    /**
     * Records that a fingerprint was seen on a day.
     *
     * @return bool True if it was not known yet (a new unique visitor).
     */
    public function markSeen(string $fingerprint, string $day): bool;

    /**
     * Returns the random salt of the day, creating it on first use.
     *
     * The salt makes fingerprints impossible to link from one day to the
     * next. It is deleted by purgeBefore(), after which the fingerprints of
     * that day can no longer be recomputed by anyone.
     */
    public function salt(string $day): string;

    /**
     * Deletes the fingerprints and salts of the days before $day.
     *
     * The daily counters are kept: they contain no personal data.
     */
    public function purgeBefore(string $day): void;

    /**
     * Totals of one page between two days, inclusive. Null means no limit.
     */
    public function stats(string $key, ?string $from = null, ?string $to = null): PageStats;

    /**
     * The most viewed pages between two days, inclusive, most viewed first.
     *
     * @return list<PageStats>
     */
    public function top(int $limit, ?string $from = null, ?string $to = null): array;
}
