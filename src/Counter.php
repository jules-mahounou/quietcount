<?php

declare(strict_types=1);

namespace Quietcount;

use Quietcount\Storage\StorageInterface;

/**
 * Counts page views and unique visitors without storing personal data.
 *
 * How a visitor is recognised during one day, without a cookie:
 *   fingerprint = sha256(salt of the day | IP | user agent | page key)
 * Only the first 32 hex characters are kept, for the current day only. The
 * salt is random and changes every day; once purge() has deleted it, nobody
 * can recompute a fingerprint, so the same person cannot be followed from
 * one day to the next, nor across pages.
 *
 * Usage:
 *   $counter = new Counter(new PdoStorage($pdo));
 *   $counter->record(new Hit('/about', $ip, $userAgent, new \DateTimeImmutable()));
 *   // once a day, e.g. from cron:
 *   $counter->purge(new \DateTimeImmutable());
 */
final class Counter
{
    public const MAX_KEY_LENGTH = 255;

    private readonly BotDetector $botDetector;

    public function __construct(
        private readonly StorageInterface $storage,
        ?BotDetector $botDetector = null,
    ) {
        $this->botDetector = $botDetector ?? new BotDetector();
    }

    public function record(Hit $hit): Outcome
    {
        if (!self::isValidKey($hit->key)) {
            return Outcome::IgnoredInvalidKey;
        }
        if ($this->botDetector->isBot($hit->userAgent)) {
            return Outcome::IgnoredBot;
        }

        $day = $hit->day();
        $fingerprint = substr(hash(
            'sha256',
            implode('|', [$this->storage->salt($day), $hit->ip, $hit->userAgent, $hit->key]),
        ), 0, 32);

        $unique = $this->storage->markSeen($fingerprint, $day);
        $this->storage->increment($hit->key, $day, $unique);

        return $unique ? Outcome::CountedUnique : Outcome::Counted;
    }

    /**
     * Forgets the fingerprints and salts of the days before $today.
     *
     * Call it at least once a day. Counters are not affected.
     */
    public function purge(\DateTimeImmutable $today): void
    {
        $this->storage->purgeBefore($today->format('Y-m-d'));
    }

    /**
     * Totals of one page. Dates are inclusive; null means no limit.
     */
    public function stats(string $key, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): PageStats
    {
        return $this->storage->stats($key, $from?->format('Y-m-d'), $to?->format('Y-m-d'));
    }

    /**
     * The most viewed pages. Dates are inclusive; null means no limit.
     *
     * @return list<PageStats>
     */
    public function top(int $limit = 20, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
    {
        return $this->storage->top($limit, $from?->format('Y-m-d'), $to?->format('Y-m-d'));
    }

    /**
     * A key is a non-empty string of printable characters, without spaces,
     * of at most 255 bytes: a path ("/about"), an identifier ("node:12")...
     */
    public static function isValidKey(string $key): bool
    {
        // preg_match() returns false on invalid UTF-8, which is refused too.
        // \z, not $: $ would also accept a key ending with a new line.
        return strlen($key) <= self::MAX_KEY_LENGTH
            && preg_match('/^[^\s\x00-\x1F\x7F]+\z/u', $key) === 1;
    }
}
