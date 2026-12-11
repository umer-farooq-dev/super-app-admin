<?php

namespace App\Support\Cache;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use WeakReference;

/**
 * One request's allowance for waiting on other requests' build locks, shared by every wait in it.
 *
 * `api_cache.lock_wait` used to be spent per lock, so a request that waits on several -- the
 * dashboard zone switch (order stats, then the leaderboard), the dispatch badge loop (one lock per
 * module) -- slept 20 s on each and ran into PHP's 30 s max_execution_time. Here the first wait
 * starts the clock and every later wait gets only what is left; once it is spent, a wait is a single
 * non-blocking attempt.
 *
 * The clock belongs to the current request object, so it starts afresh for every request --
 * including each request a feature test makes in one process. forget() resets it by hand.
 */
class LockWaitBudget
{
    /** Below this a blocking wait cannot even sleep once (Lock::block() polls every 250 ms). */
    private const MIN_BLOCK = 0.25;

    private static ?WeakReference $request = null;

    private static ?float $startedAt = null;

    /**
     * Runs $callback holding $lock, waiting at most what is left of this request's budget. A wait
     * that runs out -- or a lock that is busy once the budget is spent -- answers $onTimeout().
     */
    public static function run(Lock $lock, callable $callback, callable $onTimeout): mixed
    {
        $remaining = self::remaining();

        if ($remaining >= self::MIN_BLOCK) {
            try {
                return $lock->block($remaining, $callback);
            } catch (LockTimeoutException) {
                return $onTimeout();
            }
        }

        if (! $lock->get()) {
            return $onTimeout();
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Seconds of waiting this request has left. The first call starts the clock.
     */
    public static function remaining(): float
    {
        $request = app()->bound('request') ? app('request') : null;

        if (self::$startedAt === null || self::$request?->get() !== $request) {
            self::$request = $request ? WeakReference::create($request) : null;
            self::$startedAt = microtime(true);
        }

        return max(0.0, (float) config('api_cache.lock_wait', 20) - (microtime(true) - self::$startedAt));
    }

    public static function forget(): void
    {
        self::$request = null;
        self::$startedAt = null;
    }
}
