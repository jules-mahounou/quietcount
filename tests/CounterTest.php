<?php

declare(strict_types=1);

namespace Quietcount\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quietcount\Counter;
use Quietcount\Hit;
use Quietcount\Outcome;
use Quietcount\Storage\InMemoryStorage;

final class CounterTest extends TestCase
{
    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/133.0';
    private const OTHER_BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_7) Safari/605.1.15';

    private Counter $counter;

    protected function setUp(): void
    {
        $this->counter = new Counter(new InMemoryStorage());
    }

    public function testTheFirstViewOfAVisitorIsUnique(): void
    {
        self::assertSame(Outcome::CountedUnique, $this->visit('/about'));
        $this->assertStats('/about', views: 1, visitors: 1);
    }

    public function testTheSameVisitorOnTheSameDayCountsOneMoreViewOnly(): void
    {
        $this->visit('/about');

        self::assertSame(Outcome::Counted, $this->visit('/about'));
        $this->assertStats('/about', views: 2, visitors: 1);
    }

    public function testAnotherIpIsAnotherVisitor(): void
    {
        $this->visit('/about', ip: '203.0.113.1');

        self::assertSame(Outcome::CountedUnique, $this->visit('/about', ip: '203.0.113.2'));
        $this->assertStats('/about', views: 2, visitors: 2);
    }

    public function testAnotherBrowserIsAnotherVisitor(): void
    {
        $this->visit('/about');

        self::assertSame(Outcome::CountedUnique, $this->visit('/about', userAgent: self::OTHER_BROWSER));
    }

    public function testVisitorsAreCountedPerPage(): void
    {
        $this->visit('/about');

        self::assertSame(Outcome::CountedUnique, $this->visit('/contact'));
        $this->assertStats('/about', views: 1, visitors: 1);
        $this->assertStats('/contact', views: 1, visitors: 1);
    }

    public function testTheSameVisitorIsNewAgainTheNextDay(): void
    {
        $this->visit('/about', at: '2026-03-01 23:59:59');

        self::assertSame(Outcome::CountedUnique, $this->visit('/about', at: '2026-03-02 00:00:00'));
        $this->assertStats('/about', views: 2, visitors: 2);
    }

    public function testRobotsAreNotCounted(): void
    {
        self::assertSame(Outcome::IgnoredBot, $this->visit('/about', userAgent: 'Googlebot/2.1'));
        self::assertFalse(Outcome::IgnoredBot->isCounted());
        $this->assertStats('/about', views: 0, visitors: 0);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'with a space' => ['/about us'];
        yield 'with a new line' => ["/about\n"];
        yield 'with a control character' => ["/about\x00"];
        yield 'invalid UTF-8' => ["/caf\xE9"];
        yield 'too long' => ['/' . str_repeat('a', Counter::MAX_KEY_LENGTH)];
    }

    #[DataProvider('invalidKeys')]
    public function testInvalidKeysAreNotCounted(string $key): void
    {
        self::assertFalse(Counter::isValidKey($key));
        self::assertSame(Outcome::IgnoredInvalidKey, $this->visit($key));
        self::assertSame([], $this->counter->top());
    }

    /** @return iterable<string, array{string}> */
    public static function validKeys(): iterable
    {
        yield 'path' => ['/about'];
        yield 'path with query' => ['/search?q=php'];
        yield 'identifier' => ['node:12'];
        yield 'UTF-8' => ['/café'];
        yield 'longest allowed' => [str_repeat('a', Counter::MAX_KEY_LENGTH)];
    }

    #[DataProvider('validKeys')]
    public function testValidKeysAreCounted(string $key): void
    {
        self::assertTrue(Counter::isValidKey($key));
        self::assertTrue($this->visit($key)->isCounted());
    }

    public function testPurgeKeepsTheCounters(): void
    {
        $this->visit('/about', at: '2026-03-01 10:00:00');
        $this->counter->purge(new \DateTimeImmutable('2026-03-02'));

        $this->assertStats('/about', views: 1, visitors: 1);
    }

    public function testPurgeDoesNotForgetTheVisitorsOfToday(): void
    {
        $this->visit('/about', at: '2026-03-02 10:00:00');
        $this->counter->purge(new \DateTimeImmutable('2026-03-02'));

        self::assertSame(Outcome::Counted, $this->visit('/about', at: '2026-03-02 11:00:00'));
    }

    public function testStatsCanBeLimitedToAPeriod(): void
    {
        $this->visit('/about', at: '2026-03-01 10:00:00');
        $this->visit('/about', at: '2026-03-02 10:00:00');
        $this->visit('/about', at: '2026-03-03 10:00:00');

        $stats = $this->counter->stats(
            '/about',
            new \DateTimeImmutable('2026-03-02'),
            new \DateTimeImmutable('2026-03-03'),
        );

        self::assertSame(2, $stats->views);
    }

    public function testTopListsTheMostViewedPagesFirst(): void
    {
        $this->visit('/a');
        $this->visit('/b');
        $this->visit('/b', ip: '203.0.113.2');
        $this->visit('/c');
        $this->visit('/c', ip: '203.0.113.2');
        $this->visit('/c', ip: '203.0.113.3');

        $top = $this->counter->top(2);

        self::assertSame(['/c', '/b'], array_map(static fn ($stats) => $stats->key, $top));
        self::assertSame(3, $top[0]->views);
    }

    private function visit(
        string $key,
        string $ip = '203.0.113.1',
        string $userAgent = self::BROWSER,
        string $at = '2026-03-01 10:00:00',
    ): Outcome {
        return $this->counter->record(new Hit($key, $ip, $userAgent, new \DateTimeImmutable($at)));
    }

    private function assertStats(string $key, int $views, int $visitors): void
    {
        $stats = $this->counter->stats($key);

        self::assertSame($key, $stats->key);
        self::assertSame($views, $stats->views, 'views');
        self::assertSame($visitors, $stats->visitors, 'visitors');
    }
}
