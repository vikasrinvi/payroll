<?php

namespace App\Support;

/** Rows per page used by every table: 10 by default, up to 500. */
class PerPage
{
    public const OPTIONS = [10, 20, 50, 100, 200, 500];

    public const DEFAULT = 10;

    /**
     * A chosen size if it is one of the options, otherwise the default.
     *
     * @param  mixed  $value
     */
    public static function resolve($value): int
    {
        $value = (int) $value;

        return in_array($value, self::OPTIONS, true) ? $value : self::DEFAULT;
    }
}
