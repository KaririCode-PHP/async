<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Contract\Async\Promise as PromisePort;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\SimpleCache\CacheInterface;

/**
 * Runs PSR-16 cache calls in deferred callbacks and returns promises of
 * their results, so a caller on the loop hands the call over instead of
 * making it inline.
 *
 * Preconditions: the cache's own calls still block when they run — this
 * moves them to a later tick, it does not make them non-blocking.
 * remember() treats a cached null as a miss, since PSR-16 get() cannot
 * tell them apart.
 *
 * Thread-safety: one loop; the cache calls run in its callbacks.
 *
 * Side effects: reads and writes the PSR-16 cache on the loop's next tick;
 * remember() computes and stores a missing value.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a PSR-16 cache; psr/simple-cache is only a suggested package
 * use KaririCode\Async\Integration\CacheIntegration;
 *
 * $cache = new CacheIntegration($psr16Cache, $loop);
 *
 * $rates = $cache->remember('rates', static fn (): array => ['BRL' => 5.4], ttl: 300);
 * $rates->then(static fn (array $values) => printf("%.2f\n", $values['BRL']));
 * $loop->run();
 * ```
 *
 * References: PSR-16; ADR-008 (Optional PSR Integrations).
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @since 4.0.0
 *
 * @api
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
        /** @var Deferred<TValue|null> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
    public function storeAsync(string $key, mixed $value, ?int $ttl = null): PromiseContract
    {
        /** @var Deferred<bool> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
        /** @var Deferred<bool> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
     * Get-or-set with async computation: when $compute returns a promise, or
     * another object with then(), the value it fulfils with is stored. Until
     * then the key is still missing, and another call computes it too.
     *
     * @template TValue
     *
     * @param callable(): (TValue|PromisePort<TValue>) $compute  Called only on cache miss.
     *
     * @return PromiseContract<TValue>
     */
    public function remember(string $key, callable $compute, ?int $ttl = null): PromiseContract
    {
        /** @var Deferred<TValue> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(function () use ($key, $compute, $ttl, $deferred): void {
            try {
                $cached = $this->cache->get($key);

                if ($cached !== null) {
                    $deferred->resolve($cached);

                    return;
                }

                $store = function (mixed $value) use ($key, $ttl): mixed {
                    $this->cache->set($key, $value, $ttl);

                    return $value;
                };
                $computed = $compute();
                $deferred->resolve(
                    \is_object($computed) && method_exists($computed, 'then')
                        ? Promise::resolved($computed, $this->loop)->then($store)
                        : $store($computed),
                );
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }
}
