<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Exception\AggregateException;
use KaririCode\Async\Exception\NothingToAwaitException;
use KaririCode\Async\Exception\PromiseMisuseException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Combines promises: all() fulfils when every promise does and rejects on
 * the first rejection; race() settles like the first to settle; any()
 * fulfils with the first fulfilment and rejects with AggregateException
 * (3014) when all reject; allSettled() fulfils with every outcome.
 *
 * Preconditions: results keep the input's keys and order, whatever order
 * the promises settle in (a repeated key from a generator keeps its last
 * promise). all([]) and allSettled([]) fulfil with []; race([]) never
 * settles; any([]) rejects with PromiseMisuseException (3016).
 *
 * Thread-safety: one loop; settle the inputs from its fibers.
 *
 * Side effects: registers a handler on each input promise; the result
 * settles from those handlers.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Promise;
 * use KaririCode\Async\Core\PromiseAggregator;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 *
 * $results = (new PromiseAggregator($loop))->all([
 *     'customer' => Promise::resolved('Ana', $loop),
 *     'orders' => Promise::resolved(3, $loop),
 * ])->wait();
 *
 * assert($results === ['customer' => 'Ana', 'orders' => 3]);
 * ```
 *
 * References: ADR-001 (Independent Promise/A+ Implementation); ADR-005;
 * ECMAScript Promise combinators.
 *
 * @see https://tc39.es/ecma262/#sec-promise.all
 *
 * @since 4.0.0
 *
 * @api
 */
final class PromiseAggregator
{
    public function __construct(
        private readonly ?EventLoop $loop = null,
    ) {}

    // ── all ──────────────────────────────────────────────────────────────

    /**
     * Resolves when ALL promises fulfill, rejects on the FIRST rejection.
     *
     * @template TItem
     *
     * @param iterable<int|string, PromiseContract<TItem>> $promises
     *
     * @return PromiseContract<array<int|string, TItem>>
     */
    public function all(iterable $promises): PromiseContract
    {
        $items = $this->listed($promises);

        /** @var Deferred<array<int|string, TItem>> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $deferred = new Deferred($this->loop);

        $results = [];
        $remaining = count($items);

        if ($remaining === 0) {
            $deferred->resolve([]);
        }

        foreach ($items as $index => $promise) {
            $promise->then(
                /** @param TItem $value */
                static function (mixed $value) use ($index, $items, &$results, &$remaining, $deferred): void {
                    $results[$index] = $value;

                    // Zero only when every promise fulfilled: a rejected one never counts down
                    if (--$remaining === 0) {
                        $deferred->resolve(self::inInputOrder($items, $results));
                    }
                },
                $deferred->reject(...), // the first rejection decides; a Deferred settles once
            );
        }

        return $deferred->promise;
    }

    // ── race ─────────────────────────────────────────────────────────────

    /**
     * Settles with the FIRST promise to settle (fulfill or reject).
     *
     * @template TItem
     *
     * @param iterable<int|string, PromiseContract<TItem>> $promises
     *
     * @return PromiseContract<TItem>
     */
    public function race(iterable $promises): PromiseContract
    {
        /** @var Deferred<TItem> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $deferred = new Deferred($this->loop);

        foreach ($this->listed($promises) as $promise) { // none: the result never settles
            // The first settlement decides; a Deferred ignores the later ones
            $promise->then($deferred->resolve(...), $deferred->reject(...));
        }

        return $deferred->promise;
    }

    // ── any ──────────────────────────────────────────────────────────────

    /**
     * Resolves with the FIRST fulfillment. Rejects only when ALL reject
     * (AggregateException carries all rejection reasons).
     *
     * @template TItem
     *
     * @param iterable<int|string, PromiseContract<TItem>> $promises
     *
     * @return PromiseContract<TItem>
     */
    public function any(iterable $promises): PromiseContract
    {
        $items = $this->listed($promises);

        if ($items === []) {
            return Promise::rejected(
                NothingToAwaitException::forAny(),
                $this->loop,
            );
        }

        /** @var Deferred<TItem> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $deferred = new Deferred($this->loop);
        $errors = [];
        $remaining = count($items);

        foreach ($items as $index => $promise) {
            $promise->then(
                $deferred->resolve(...), // the first fulfilment decides; a Deferred settles once
                static function (\Throwable $reason) use ($index, $items, &$errors, &$remaining, $deferred): void {
                    $errors[$index] = $reason;

                    // Zero only when every promise rejected: a fulfilled one never counts down
                    if (--$remaining === 0) {
                        /** @var non-empty-list<\Throwable> $reasons the analysers do not count: one reason per promise, and any() returned early for none (E-077). */
                        $reasons = array_values(self::inInputOrder($items, $errors));
                        $deferred->reject(AggregateException::allRejected($reasons));
                    }
                },
            );
        }

        return $deferred->promise;
    }

    // ── allSettled ───────────────────────────────────────────────────────

    /**
     * Resolves when ALL promises settle, regardless of outcome.
     *
     * Each result entry: ['status' => 'fulfilled', 'value' => ...] or
     *                     ['status' => 'rejected', 'reason' => ...].
     *
     * @template TItem
     *
     * @param iterable<int|string, PromiseContract<TItem>> $promises
     *
     * @return PromiseContract<array<int|string, array{status: string, value?: mixed, reason?: \Throwable}>>
     */
    public function allSettled(iterable $promises): PromiseContract
    {
        $items = $this->listed($promises);

        /** @var Deferred<array<int|string, array{status: string, value?: mixed, reason?: \Throwable}>> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $deferred = new Deferred($this->loop);

        $results = [];
        $remaining = count($items);

        if ($remaining === 0) {
            $deferred->resolve([]);
        }

        foreach ($items as $index => $promise) {
            $promise->then(
                function (mixed $value) use ($index, $items, &$results, &$remaining, $deferred): void {
                    $results[$index] = ['status' => 'fulfilled', 'value' => $value];
                    --$remaining;

                    if ($remaining === 0) {
                        $deferred->resolve(self::inInputOrder($items, $results));
                    }
                },
                function (\Throwable $reason) use ($index, $items, &$results, &$remaining, $deferred): void {
                    $results[$index] = ['status' => 'rejected', 'reason' => $reason];
                    --$remaining;

                    if ($remaining === 0) {
                        $deferred->resolve(self::inInputOrder($items, $results));
                    }
                },
            );
        }

        return $deferred->promise;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * The results keyed and ordered like the input, whatever order the
     * promises settled in.
     *
     * @template TResult
     *
     * @param array<int|string, PromiseContract<mixed>> $items
     * @param array<int|string, TResult>                $results one per item
     *
     * @return array<int|string, TResult>
     */
    private static function inInputOrder(array $items, array $results): array
    {
        $ordered = [];

        foreach (array_keys($items) as $key) {
            $ordered[$key] = $results[$key];
        }

        return $ordered;
    }

    /**
     * @template TItem
     *
     * @param iterable<int|string, PromiseContract<TItem>> $promises
     *
     * @return array<int|string, PromiseContract<TItem>>
     */
    private function listed(iterable $promises): array
    {
        if ($promises instanceof \Traversable) {
            return iterator_to_array($promises, true);
        }

        return $promises;
    }
}
