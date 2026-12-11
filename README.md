# quietcount

[![tests](https://github.com/jules-mahounou/quietcount/actions/workflows/tests.yml/badge.svg)](https://github.com/jules-mahounou/quietcount/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/packagist/v/jules-mahounou/quietcount)](https://packagist.org/packages/jules-mahounou/quietcount)
[![PHP version](https://img.shields.io/packagist/dependency-v/jules-mahounou/quietcount/php)](https://packagist.org/packages/jules-mahounou/quietcount)
[![Downloads](https://img.shields.io/packagist/dt/jules-mahounou/quietcount)](https://packagist.org/packages/jules-mahounou/quietcount)
[![License](https://img.shields.io/packagist/l/jules-mahounou/quietcount)](LICENSE)

Cookieless, privacy-friendly page view counter for PHP.

quietcount counts **views** and **unique visitors** per page and per day, without cookies and without storing any personal data. No consent banner is needed for it, and there is no third-party service: the numbers stay in your own database.

> **Status:** early release (0.x). The API may still change before 1.0.

## How it works

A visitor is recognised during one day only, without a cookie:

```
fingerprint = sha256(salt of the day | IP | user agent | page)
```

- The IP address and user agent are used in memory to compute the fingerprint, and are **never stored**.
- The salt is random and **changes every day**. Once it is purged, nobody can recompute a fingerprint, so the same person cannot be followed from one day to the next, nor from one page to another.
- Only the daily totals are kept: page, day, views, visitors.
- Honest robots (search engines, link previews, monitors, HTTP clients) are ignored.

## Requirements

- PHP 8.1 or later
- PDO with SQLite, MySQL/MariaDB or PostgreSQL

## Installation

```bash
composer require jules-mahounou/quietcount
```

## Usage

```php
use Quietcount\Counter;
use Quietcount\Hit;
use Quietcount\Storage\PdoStorage;

$storage = new PdoStorage($pdo);   // tables are prefixed with "quietcount_"
$storage->createSchema();          // once, at installation

$counter = new Counter($storage);

// On each page view:
$outcome = $counter->record(new Hit(
    key: '/about',
    ip: $_SERVER['REMOTE_ADDR'],
    userAgent: $_SERVER['HTTP_USER_AGENT'] ?? '',
    at: new DateTimeImmutable(),
));

// Once a day, from cron: forget the fingerprints and salts of past days.
$counter->purge(new DateTimeImmutable());
```

`record()` returns an `Outcome`: `Counted`, `CountedUnique`, `IgnoredBot` or `IgnoredInvalidKey`.

### Reading the statistics

```php
$stats = $counter->stats('/about', from: new DateTimeImmutable('-30 days'));
echo "{$stats->views} views, {$stats->visitors} visitors";

foreach ($counter->top(10) as $page) {
    echo "{$page->key}: {$page->views}\n";
}
```

"Visitors" is the sum of daily unique visitors: someone who comes back on three different days counts three times.

### Signing page keys

If views are sent to an endpoint from the browser, anyone could post made-up page keys. `KeySigner` lets the endpoint accept only the keys your pages rendered:

```php
use Quietcount\KeySigner;

$signer = new KeySigner($secret);          // at least 16 characters

// In the page:
$signature = $signer->sign('/about');

// In the endpoint:
if (!$signer->verify($key, $signature)) {
    http_response_code(400);
    exit;
}
```

The signature depends only on the key, so it stays valid in cached pages.

## License

MIT, see [LICENSE](LICENSE).
