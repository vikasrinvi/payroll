<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Caches rendered table pages / report rows per filter combination.
 *
 * Each group has a version stamp that is part of every cache key. Any change
 * to the underlying data bumps the stamp, so old entries are simply never read
 * again (and expire on their own) — no stale data is shown.
 */
class TableCache
{
    private const TTL_SECONDS = 600;

    public static function remember(string $group, array $params, callable $callback)
    {
        // A category user's rows are their category's only: never shared with another user.
        $params['__access'] = CategoryAccess::cacheKey();
        ksort($params);
        $key = self::prefix($group) . ':' . self::version($group) . ':' . md5(json_encode($params));
        // Something was read for this version: the next change must bump again.
        self::state()['clean'][$group] = false;

        return Cache::remember($key, self::TTL_SECONDS, $callback);
    }

    public static function version(string $group): string
    {
        return (string) Cache::get(self::prefix($group) . ':version', '0');
    }

    public static function bump(string ...$groups): void
    {
        foreach ($groups as $group) {
            Cache::forever(self::prefix($group) . ':version', uniqid('', true));
        }
    }

    /**
     * Cheap "data changed" signal for model events. A bulk save touching
     * thousands of rows bumps once (not once per row), plus once more when the
     * request ends so nothing read half-way through a long save stays cached.
     */
    public static function touch(string ...$groups): void
    {
        $state = self::state();

        foreach ($groups as $group) {
            if (empty($state['clean'][$group])) {
                self::bump($group);
                $state['clean'][$group] = true;
            }
            $state['pending'][$group] = true;
        }

        if (empty($state['registered'])) {
            $state['registered'] = true;
            app()->terminating(function () use ($state) {
                foreach (array_keys($state['pending'] ?? []) as $group) {
                    self::bump($group);
                }
                $state['pending'] = [];
            });
        }
    }

    /** Per-application (per-request) bookkeeping. */
    private static function state(): \ArrayObject
    {
        $app = app();
        if (! $app->bound('table-cache.state')) {
            $app->instance('table-cache.state', new \ArrayObject(['clean' => [], 'pending' => [], 'registered' => false]));
        }

        return $app->make('table-cache.state');
    }

    /** Scoped to the database in use, so two databases sharing one cache never mix. */
    private static function prefix(string $group): string
    {
        $connection = config('database.default');

        return 'table:' . $connection . ':' . config("database.connections.{$connection}.database") . ':' . $group;
    }
}
