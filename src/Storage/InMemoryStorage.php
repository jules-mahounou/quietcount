<?php

declare(strict_types=1);

namespace Quietcount\Storage;

use Quietcount\PageStats;

/**
 * Storage kept in PHP memory, lost at the end of the request.
 *
 * Meant for tests and examples, not for production.
 */
final class InMemoryStorage implements StorageInterface
{
    /** @var array<string, array<string, array{views: int, visitors: int}>> key => day => counts */
    private array $daily = [];

    /** @var array<string, string> fingerprint => day */
    private array $seen = [];

    /** @var array<string, string> day => salt */
    private array $salts = [];

    public function increment(string $key, string $day, bool $unique): void
    {
        $this->daily[$key][$day] ??= ['views' => 0, 'visitors' => 0];
        $this->daily[$key][$day]['views']++;
        if ($unique) {
            $this->daily[$key][$day]['visitors']++;
        }
    }

    public function markSeen(string $fingerprint, string $day): bool
    {
        if (isset($this->seen[$fingerprint])) {
            return false;
        }
        $this->seen[$fingerprint] = $day;

        return true;
    }

    public function salt(string $day): string
    {
        return $this->salts[$day] ??= bin2hex(random_bytes(32));
    }

    public function purgeBefore(string $day): void
    {
        $this->seen = array_filter($this->seen, static fn (string $d): bool => $d >= $day);
        $this->salts = array_filter($this->salts, static fn (string $d): bool => $d >= $day, ARRAY_FILTER_USE_KEY);
    }

    public function stats(string $key, ?string $from = null, ?string $to = null): PageStats
    {
        $views = 0;
        $visitors = 0;
        foreach ($this->daily[$key] ?? [] as $day => $counts) {
            if (self::inRange((string) $day, $from, $to)) {
                $views += $counts['views'];
                $visitors += $counts['visitors'];
            }
        }

        return new PageStats($key, $views, $visitors);
    }

    public function top(int $limit, ?string $from = null, ?string $to = null): array
    {
        $all = [];
        foreach (array_keys($this->daily) as $key) {
            $stats = $this->stats((string) $key, $from, $to);
            if ($stats->views > 0) {
                $all[] = $stats;
            }
        }
        usort($all, static fn (PageStats $a, PageStats $b): int => [$b->views, $a->key] <=> [$a->views, $b->key]);

        return array_slice($all, 0, max(0, $limit));
    }

    private static function inRange(string $day, ?string $from, ?string $to): bool
    {
        return ($from === null || $day >= $from) && ($to === null || $day <= $to);
    }
}
