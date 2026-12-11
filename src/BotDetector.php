<?php

declare(strict_types=1);

namespace Quietcount;

/**
 * Recognises robots from their user agent.
 *
 * This is a best-effort filter for honest robots (search engines, link
 * previews, uptime monitors, HTTP libraries). Robots that pretend to be a
 * browser are not detected; the JavaScript beacon used by most integrations
 * already keeps out the ones that do not run JavaScript.
 */
final class BotDetector
{
    private const DEFAULT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'scrap', 'fetch', 'preview',
        'monitor', 'uptime', 'pingdom', 'lighthouse', 'pagespeed', 'headless',
        'phantomjs', 'puppeteer', 'playwright', 'selenium',
        'curl', 'wget', 'python-requests', 'python-urllib', 'httpclient',
        'okhttp', 'go-http-client', 'java/', 'libwww', 'guzzle', 'axios',
        'facebookexternalhit', 'whatsapp', 'telegram', 'embedly', 'quora link',
        'mediapartners-google', 'adsbot', 'feedfetcher', 'validator',
    ];

    /** @var list<string> */
    private array $patterns;

    /**
     * @param list<string> $extraPatterns Lower-case fragments to add to the
     *                                    default list.
     */
    public function __construct(array $extraPatterns = [])
    {
        $this->patterns = array_values(array_unique(array_merge(
            self::DEFAULT_PATTERNS,
            array_map('strtolower', $extraPatterns),
        )));
    }

    public function isBot(string $userAgent): bool
    {
        $userAgent = strtolower(trim($userAgent));

        // Every real browser sends a user agent.
        if ($userAgent === '') {
            return true;
        }

        foreach ($this->patterns as $pattern) {
            if (str_contains($userAgent, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
