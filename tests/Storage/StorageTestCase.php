<?php

declare(strict_types=1);

namespace Quietcount\Tests\Storage;

use PHPUnit\Framework\TestCase;
use Quietcount\PageStats;
use Quietcount\Storage\StorageInterface;

/**
 * The behaviour every storage must have.
 *
 * Each implementation gets its own subclass, so they are all held to the
 * same contract.
 */
abstract class StorageTestCase extends TestCase
{
    abstract protected function createStorage(): StorageInterface;

    public function testAnUnknownPageHasNoViews(): void
    {
        $stats = $this->createStorage()->stats('/unknown');

        self::assertSame(['/unknown', 0, 0], [$stats->key, $stats->views, $stats->visitors]);
    }

    public function testIncrementAddsViewsAndUniqueVisitors(): void
    {
        $storage = $this->createStorage();
        $storage->increment('/about', '2026-03-01', true);
        $storage->increment('/about', '2026-03-01', false);
        $storage->increment('/about', '2026-03-02', true);

        $stats = $storage->stats('/about');

        self::assertSame(3, $stats->views);
        self::assertSame(2, $stats->visitors);
    }

    public function testPageKeysAreCaseSensitive(): void
    {
        $storage = $this->createStorage();
        $storage->increment('/About', '2026-03-01', true);

        self::assertSame(0, $storage->stats('/about')->views);
    }

    public function testAFingerprintIsNewOnlyOnce(): void
    {
        $storage = $this->createStorage();

        self::assertTrue($storage->markSeen('fingerprint-1', '2026-03-01'));
        self::assertFalse($storage->markSeen('fingerprint-1', '2026-03-01'));
        self::assertTrue($storage->markSeen('fingerprint-2', '2026-03-01'));
    }

    public function testTheSaltIsStableForADay(): void
    {
        $storage = $this->createStorage();

        self::assertSame($storage->salt('2026-03-01'), $storage->salt('2026-03-01'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $storage->salt('2026-03-01'));
    }

    public function testEachDayHasItsOwnSalt(): void
    {
        $storage = $this->createStorage();

        self::assertNotSame($storage->salt('2026-03-01'), $storage->salt('2026-03-02'));
    }

    public function testPurgeForgetsFingerprintsAndSaltsOfPastDays(): void
    {
        $storage = $this->createStorage();
        $storage->markSeen('fingerprint-1', '2026-03-01');
        $oldSalt = $storage->salt('2026-03-01');

        $storage->purgeBefore('2026-03-02');

        self::assertTrue($storage->markSeen('fingerprint-1', '2026-03-01'), 'The fingerprint is forgotten.');
        self::assertNotSame($oldSalt, $storage->salt('2026-03-01'), 'The salt is forgotten.');
    }

    public function testPurgeKeepsTheCurrentDay(): void
    {
        $storage = $this->createStorage();
        $storage->markSeen('fingerprint-1', '2026-03-02');
        $salt = $storage->salt('2026-03-02');

        $storage->purgeBefore('2026-03-02');

        self::assertFalse($storage->markSeen('fingerprint-1', '2026-03-02'));
        self::assertSame($salt, $storage->salt('2026-03-02'));
    }

    public function testPurgeKeepsTheCounters(): void
    {
        $storage = $this->createStorage();
        $storage->increment('/about', '2026-03-01', true);

        $storage->purgeBefore('2026-03-02');

        self::assertSame(1, $storage->stats('/about')->views);
    }

    public function testStatsIncludeBothEndsOfThePeriod(): void
    {
        $storage = $this->createStorage();
        foreach (['2026-03-01', '2026-03-02', '2026-03-03', '2026-03-04'] as $day) {
            $storage->increment('/about', $day, true);
        }

        self::assertSame(2, $storage->stats('/about', '2026-03-02', '2026-03-03')->views);
        self::assertSame(3, $storage->stats('/about', '2026-03-02')->views);
        self::assertSame(2, $storage->stats('/about', null, '2026-03-02')->views);
    }

    public function testTopSortsByViewsThenByKey(): void
    {
        $storage = $this->createStorage();
        $this->addViews($storage, '/b', 2);
        $this->addViews($storage, '/a', 2);
        $this->addViews($storage, '/c', 5);
        $this->addViews($storage, '/d', 1);

        self::assertSame(['/c', '/a', '/b'], $this->keys($storage->top(3)));
    }

    public function testTopCanBeLimitedToAPeriod(): void
    {
        $storage = $this->createStorage();
        $storage->increment('/old', '2026-02-01', true);
        $storage->increment('/new', '2026-03-01', true);

        $top = $storage->top(10, '2026-03-01', '2026-03-31');

        self::assertSame(['/new'], $this->keys($top));
        self::assertSame(1, $top[0]->visitors);
    }

    public function testTopWithAZeroOrNegativeLimitIsEmpty(): void
    {
        $storage = $this->createStorage();
        $storage->increment('/about', '2026-03-01', true);

        self::assertSame([], $storage->top(0));
        self::assertSame([], $storage->top(-1));
    }

    private function addViews(StorageInterface $storage, string $key, int $views): void
    {
        for ($i = 0; $i < $views; $i++) {
            $storage->increment($key, '2026-03-01', $i === 0);
        }
    }

    /**
     * @param list<PageStats> $top
     * @return list<string>
     */
    private function keys(array $top): array
    {
        return array_map(static fn (PageStats $stats): string => $stats->key, $top);
    }
}
