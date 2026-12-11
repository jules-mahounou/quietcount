<?php

declare(strict_types=1);

namespace Quietcount;

/**
 * One page view, as received from the visitor.
 *
 * The IP address and the user agent are only used, in memory, to recognise
 * the same visitor during the same day. They are never stored.
 */
final class Hit
{
    public function __construct(
        public readonly string $key,
        public readonly string $ip,
        public readonly string $userAgent,
        public readonly \DateTimeImmutable $at,
    ) {
    }

    /**
     * The day the hit belongs to, as Y-m-d in the timezone of $at.
     */
    public function day(): string
    {
        return $this->at->format('Y-m-d');
    }
}
