<?php

declare(strict_types=1);

namespace Quietcount;

/**
 * Views and unique visitors of one page over a period.
 *
 * "Visitors" is the sum of daily unique visitors: someone who comes back on
 * three different days counts three times.
 */
final class PageStats
{
    public function __construct(
        public readonly string $key,
        public readonly int $views,
        public readonly int $visitors,
    ) {
    }
}
