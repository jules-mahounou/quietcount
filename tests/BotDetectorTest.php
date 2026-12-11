<?php

declare(strict_types=1);

namespace Quietcount\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quietcount\BotDetector;

final class BotDetectorTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function browsers(): iterable
    {
        yield 'Chrome on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'];
        yield 'Firefox on Linux' => ['Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'];
        yield 'Safari on iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'];
    }

    /** @return iterable<string, array{string}> */
    public static function robots(): iterable
    {
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'];
        yield 'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'];
        yield 'Facebook link preview' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'];
        yield 'curl' => ['curl/8.5.0'];
        yield 'Guzzle' => ['GuzzleHttp/7'];
        yield 'Headless Chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36'];
        yield 'empty user agent' => [''];
        yield 'blank user agent' => ['   '];
    }

    #[DataProvider('browsers')]
    public function testBrowsersAreNotRobots(string $userAgent): void
    {
        self::assertFalse((new BotDetector())->isBot($userAgent));
    }

    #[DataProvider('robots')]
    public function testRobotsAreRecognised(string $userAgent): void
    {
        self::assertTrue((new BotDetector())->isBot($userAgent));
    }

    public function testMatchingIgnoresCase(): void
    {
        self::assertTrue((new BotDetector())->isBot('SOMECRAWLER/1.0'));
    }

    public function testExtraPatternsAreAddedInLowerCase(): void
    {
        $detector = new BotDetector(['MyInternalChecker']);

        self::assertTrue($detector->isBot('myinternalchecker/2.0'));
        self::assertTrue($detector->isBot('Googlebot/2.1'), 'The default patterns are kept.');
    }
}
