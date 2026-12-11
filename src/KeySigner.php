<?php

declare(strict_types=1);

namespace Quietcount;

/**
 * Signs page keys so that only pages rendered by the site can be counted.
 *
 * The page puts the key and its signature in the beacon; the endpoint
 * refuses any key whose signature does not match. Without it, anyone could
 * post made-up keys and fill the statistics with junk. The signature only
 * depends on the key, so it stays valid in cached pages.
 */
final class KeySigner
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $secret,
    ) {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('The signing secret must be at least 16 characters long.');
        }
    }

    public function sign(string $key): string
    {
        return hash_hmac('sha256', $key, $this->secret);
    }

    public function verify(string $key, string $signature): bool
    {
        return hash_equals($this->sign($key), $signature);
    }
}
