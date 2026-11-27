<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Exception\PromiseException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Combinators for composing multiple promises.
 *
 * Modeled after the ES2020+ Promise static methods with the same
 * semantics: all(), race(), any(), allSettled().
 *
 * Example:
 *
 *     use KaririCode\Async\Core\PromiseAggregator;
 *
 *     $aggregator = new PromiseAggregator($loop);
 *     $aggregator->all(['user' => $userPromise, 'orders' => $ordersPromise]) // keys are kept
 *         ->then(static fn (array $results) => render($results['user'], $results['orders']));
 *     $fastest = $aggregator->race([$primary, $mirror]);
 *
 * @since 4.0.0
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
     * @param iterable<int|string, PromiseContract<mixed>> $promises
     *
     * @return PromiseContract<array<int|string, mixed>>
     */
    public function all(iterable $promises): PromiseContract
    {
        $items = $this->toArray($promises);

        if ($items === []) {
            /** @var array<int|string, mixed> $none */
            $none = [];
            return Promise::resolved($none, $this->loop);
        }

        /** @var Deferred<array<int|string, mixed>> $deferred */

        $deferred = new Deferred($this->loop);
        $results = [];
        $remaining = count($items);
        $settled = false;

        foreach ($items as $index => $promise) {
            $promise->then(
                function (mixed $value) use ($index, &$results, &$remaining, &$settled, $deferred): void {
                    if ($settled) {
                        return;
                    }

                    $results[$index] = $value;
                    --$remaining;

                    if ($remaining === 0) {
                        $settled = true;
                        ksort($results);
                        $deferred->resolve($results);
                    }
                },
                function (\Throwable $reason) use (&$settled, $deferred): void {
                    if ($settled) {
                        return;
                    }

                    $settled = true;
                    $deferred->reject($reason);
                },
            );
        }

        return $deferred->promise;
    }

    // ── race ─────────────────────────────────────────────────────────────

    /**
     * Settles with the FIRST promise to settle (fulfill or reject).
     *
     * @param iterable<int|string, PromiseContract<mixed>> $promises
     *
     * @return PromiseContract<mixed>
     */
    public function race(iterable $promises): PromiseContract
    {
        $items = $this->toArray($promises);

        if ($items === []) {
            // race([]) never settles — return a perpetually pending promise
            return new Promise(loop: $this->loop);
        }

        $deferred = new Deferred($this->loop);
        $settled = false;

        foreach ($items as $promise) {
            $promise->then(
                function (mixed $value) use (&$settled, $deferred): void {
                    if ($settled) {
                        return;
                    }

                    $settled = true;
                    $deferred->resolve($value);
                },
                function (\Throwable $reason) use (&$settled, $deferred): void {
                    if ($settled) {
                        return;
                    }

                    $settled = true;
                    $deferred->reject($reason);
                },
            );
        }

        return $deferred->promise;
    }

    // ── any ──────────────────────────────────────────────────────────────

    /**
     * Resolves with the FIRST fulfillment. Rejects only when ALL reject
     * (AggregateException carries all rejection reasons).
     *
     * @param iterable<int|string, PromiseContract<mixed>> $promises
     *
     * @return PromiseContract<mixed>
     */
    public function any(iterable $promises): PromiseContract
    {
        $items = $this->toArray($promises);

        if ($items === []) {
            return Promise::rejected(
                PromiseException::emptyAggregate('any'),
                $this->loop,
            );
        }

        $deferred = new Deferred($this->loop);
        $errors = [];
        $remaining = count($items);
        $settled = false;

        foreach ($items as $index => $promise) {
            $promise->then(
                function (mixed $value) use (&$settled, $deferred): void {
                    if ($settled) {
                        return;
                    }

                    $settled = true;
                    $deferred->resolve($value);
                },
                function (\Throwable $reason) use ($index, &$errors, &$remaining, &$settled, $deferred): void {
                    if ($settled) {
                        return;
                    }

                    $errors[$index] = $reason;
                    --$remaining;

                    if ($remaining === 0) {
                        $settled = true;
                        ksort($errors);
                        $deferred->reject(
                            AggregateException::allRejected(array_values($errors)),
                        );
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
     * @param iterable<int|string, PromiseContract<mixed>> $promises
     *
     * @return PromiseContract<array<int|string, array{status: string, value?: mixed, reason?: \Throwable}>>
     */
    public function allSettled(iterable $promises): PromiseContract
    {
        $items = $this->toArray($promises);

        if ($items === []) {
            /** @var array<int|string, array{status: string, value?: mixed, reason?: \Throwable}> $none */
            $none = [];
            return Promise::resolved($none, $this->loop);
        }

        /** @var Deferred<array<int|string, array{status: string, value?: mixed, reason?: \Throwable}>> $deferred */

        $deferred = new Deferred($this->loop);
        /** @var array<int|string, array{status: string, value?: mixed, reason?: \Throwable}> $results */
        $results = [];
        $remaining = count($items);

        foreach ($items as $index => $promise) {
            $promise->then(
                function (mixed $value) use ($index, &$results, &$remaining, $deferred): void {
                    $results[$index] = ['status' => 'fulfilled', 'value' => $value];
                    --$remaining;

                    if ($remaining === 0) {
                        ksort($results);
                        $deferred->resolve($results);
                    }
                },
                function (\Throwable $reason) use ($index, &$results, &$remaining, $deferred): void {
                    $results[$index] = ['status' => 'rejected', 'reason' => $reason];
                    --$remaining;

                    if ($remaining === 0) {
                        ksort($results);
                        $deferred->resolve($results);
                    }
                },
            );
        }

        return $deferred->promise;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * @param iterable<int|string, PromiseContract<mixed>> $promises
     *
     * @return array<int|string, PromiseContract<mixed>>
     */
    private function toArray(iterable $promises): array
    {
        if ($promises instanceof \Traversable) {
            return iterator_to_array($promises, true);
        }

        return $promises;
    }
}
