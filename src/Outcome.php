<?php

declare(strict_types=1);

namespace Quietcount;

/**
 * What Counter::record() did with a hit.
 */
enum Outcome: string
{
    /** Counted as a view; the visitor had already seen this page today. */
    case Counted = 'counted';

    /** Counted as a view and as a new unique visitor for this page today. */
    case CountedUnique = 'counted_unique';

    /** Ignored: the user agent looks like a robot. */
    case IgnoredBot = 'ignored_bot';

    /** Ignored: the page key is not valid. */
    case IgnoredInvalidKey = 'ignored_invalid_key';

    public function isCounted(): bool
    {
        return $this === self::Counted || $this === self::CountedUnique;
    }
}
