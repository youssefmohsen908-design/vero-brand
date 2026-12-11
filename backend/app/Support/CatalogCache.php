<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Short-lived cache for public catalogue data (home page, categories, sitemap).
 *
 * Thousands of shoppers hitting the same page should cost one database query per
 * TTL, not one per visitor. Every admin change to a product, category or banner
 * bumps a version number that is part of every key, so old entries are simply never
 * read again and shoppers see the change immediately.
 */
class CatalogCache
{
    private const VERSION_KEY = 'catalog.version';

    public const TTL = 120;

    public static function remember(string $key, Closure $callback, int $ttl = self::TTL): mixed
    {
        return Cache::remember('catalog.' . static::version() . '.' . $key, $ttl, $callback);
    }

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);   // an evicted key reads as 1; flush() re-seeds it with a timestamp, so it can never go back to an old number
    }

    public static function flush(): void
    {
        // Seed with the current time (not 1): if the cache Redis evicts this key, the next version is always higher than any
        // version used before, so stale 'catalog.<old>.*' entries can never be read again.
        Cache::add(self::VERSION_KEY, time());
        Cache::increment(self::VERSION_KEY);
    }
}
