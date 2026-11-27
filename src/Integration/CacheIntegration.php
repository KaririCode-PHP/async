<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\SimpleCache\CacheInterface;

/**
 * Async wrapper for PSR-16 SimpleCache operations.
 *
 * Wraps synchronous cache calls in deferred promises so they execute
 * on the next event-loop tick without blocking the current fiber.
 *
 * Side effects: reads and writes the PSR-16 cache on the loop's next tick;
 * remember() computes and stores a missing value.
 *
 * Example:
 *
 *     use KaririCode\Async\Integration\CacheIntegration;
 *
 *     $cache = new CacheIntegration($psr16Cache, $loop);
 *     $cache->remember('rates', static fn (): array => $client->fetchRates(), ttl: 300)
 *         ->then(static fn (array $rates) => render($rates));
 *
 * @since 4.0.0
 */
final class CacheIntegration
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly EventLoop $loop,
    ) {}

    /**
     * @template TValue
     *
     * @param TValue $default
     *
     * @return PromiseContract<TValue|null>
     */
    public function getAsync(string $key, mixed $default = null): PromiseContract
    {
        /** @var Deferred<TValue|null> $deferred */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(function () use ($key, $default, $deferred): void {
            try {
                $deferred->resolve($this->cache->get($key, $default));
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }

    /**
     * @return PromiseContract<bool>
     */
    public function setAsync(string $key, mixed $value, ?int $ttl = null): PromiseContract
    {
        /** @var Deferred<bool> $deferred */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(function () use ($key, $value, $ttl, $deferred): void {
            try {
                $deferred->resolve($this->cache->set($key, $value, $ttl));
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }

    /**
     * @return PromiseContract<bool>
     */
    public function deleteAsync(string $key): PromiseContract
    {
        /** @var Deferred<bool> $deferred */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(function () use ($key, $deferred): void {
            try {
                $deferred->resolve($this->cache->delete($key));
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }

    /**
     * Get-or-set with async computation.
     *
     * @template TValue
     *
     * @param callable(): TValue $compute  Called only on cache miss.
     *
     * @return PromiseContract<TValue>
     */
    public function remember(string $key, callable $compute, ?int $ttl = null): PromiseContract
    {
        /** @var Deferred<TValue> $deferred */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(function () use ($key, $compute, $ttl, $deferred): void {
            try {
                $cached = $this->cache->get($key);

                if ($cached !== null) {
                    $deferred->resolve($cached);

                    return;
                }

                $value = $compute();
                $this->cache->set($key, $value, $ttl);
                $deferred->resolve($value);
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }
}
