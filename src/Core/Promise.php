<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\PromiseException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Independent Promise/A+ implementation.
 *
 * Uses the EventLoop for non-blocking wait() and deferred callback
 * execution, but the settlement state machine is self-contained.
 *
 * Resolution procedure (spec §2.3):
 *   1. If resolved with itself → reject with TypeError.
 *   2. If resolved with another Promise → adopt its state.
 *   3. If resolved with a thenable → call thenable.then once.
 *   4. Otherwise → fulfill with the value.
 *
 * Callbacks registered via then/catch/finally execute asynchronously
 * on the next event-loop tick (spec §2.2.4) to guarantee consistent
 * ordering regardless of whether the promise is already settled.
 *
 * Preconditions: settles once, later settlements being ignored; handlers are
 * deferred to the loop, or run synchronously without one. wait() returns at
 * once when settled and, with a loop, suspends the fiber or runs the loop
 * until settled; without a loop, wait() on a pending promise throws
 * PromiseException (3015) at once.
 *
 * Thread-safety: bound to one loop: settle it and wait() on it from that
 * loop's fibers.
 *
 * Side effects: settling defers the handlers to the event loop, or runs them
 * at once without a loop; wait() suspends the current fiber, or runs the
 * loop from the main context, until the promise settles.
 *
 * References: ADR-001 (Independent Promise/A+ Implementation).
 *
 * Example:
 *
 *     use KaririCode\Async\Core\Promise;
 *
 *     $promise = new Promise(static function (callable $resolve, callable $reject): void {
 *         $resolve(21);
 *     }, $loop);
 *     $doubled = $promise->then(static fn (int $value): int => $value * 2);
 *     $ready = Promise::resolved('cached', $loop); // already fulfilled
 *
 * @template TValue
 *
 * @implements PromiseContract<TValue>
 *
 * @since 4.0.0
 */
final class Promise implements PromiseContract
{
    public private(set) PromiseState $state = PromiseState::Pending;

    /** @var TValue|null */
    private mixed $value = null;

    private ?\Throwable $reason = null;

    /** @var list<array{onFulfilled: ?callable, onRejected: ?callable, child: self<mixed>}> */
    private array $handlers = [];

    private ?EventLoop $loop;

    /**
     * @param (callable(callable(TValue): void, callable(\Throwable): void): void)|null $executor
     * @param EventLoop|null $loop  Without one, handlers run synchronously when the promise
     *                             settles and wait() cannot block.
     */
    public function __construct(?callable $executor = null, ?EventLoop $loop = null)
    {
        $this->loop = $loop;

        if ($executor !== null) {
            try {
                $executor(
                    fn(mixed $value) => $this->resolve($value),
                    fn(\Throwable $reason) => $this->reject($reason),
                );
            } catch (\Throwable $e) {
                $this->reject($e);
            }
        }
    }

    // ── Settlement ───────────────────────────────────────────────────────

    /**
     * Fulfills or adopts depending on value type.
     *
     * @param TValue|PromiseContract<TValue> $value
     */
    public function resolve(mixed $value): void
    {
        if ($this->state !== PromiseState::Pending) {
            return;
        }

        // §2.3.1 — cannot resolve with self
        if ($value === $this) {
            $this->reject(PromiseException::resolutionCycle());

            return;
        }

        // §2.3.2 — adopt another promise
        if ($value instanceof PromiseContract) {
            $value->then(
                fn(mixed $v) => $this->resolve($v),
                fn(\Throwable $r) => $this->reject($r),
            );

            return;
        }

        // §2.3.3 — thenable
        if (is_object($value) && method_exists($value, 'then')) {
            $called = false;

            try {
                $value->then(
                    function (mixed $v) use (&$called): void {
                        if ($called) {
                            return;
                        }
                        $called = true;
                        $this->resolve($v);
                    },
                    function (\Throwable $r) use (&$called): void {
                        if ($called) {
                            return;
                        }
                        $called = true;
                        $this->reject($r);
                    },
                );
            } catch (\Throwable $e) {
                if (!$called) {
                    $this->reject($e);
                }
            }

            return;
        }

        // §2.3.4 — plain value
        $this->fulfill($value);
    }

    /**
     * @param TValue $value
     */
    private function fulfill(mixed $value): void
    {
        if ($this->state !== PromiseState::Pending) {
            return;
        }

        $this->state = PromiseState::Fulfilled;
        $this->value = $value;
        $this->drainHandlers();
    }

    public function reject(\Throwable $reason): void
    {
        if ($this->state !== PromiseState::Pending) {
            return;
        }

        $this->state = PromiseState::Rejected;
        $this->reason = $reason;
        $this->drainHandlers();
    }

    // ── Chaining (spec §2.2) ─────────────────────────────────────────────

    /**
     * @template TNext
     *
     * @param (callable(TValue): TNext)|null  $onFulfilled
     * @param (callable(\Throwable): TNext)|null $onRejected
     *
     * @return PromiseContract<TNext>
     */
    #[\Override]
    public function then(?callable $onFulfilled = null, ?callable $onRejected = null): PromiseContract
    {
        /** @var self<TNext> $child */
        $child = new self(loop: $this->loop);

        $this->handlers[] = [
            'onFulfilled' => $onFulfilled,
            'onRejected' => $onRejected,
            'child' => $child,
        ];

        if ($this->state->isSettled()) {
            $this->drainHandlers();
        }

        return $child;
    }

    #[\Override]
    public function catch(callable $onRejected): PromiseContract
    {
        return $this->then(null, $onRejected);
    }

    #[\Override]
    public function finally(callable $onFinally): PromiseContract
    {
        return $this->then(
            function (mixed $value) use ($onFinally): mixed {
                $onFinally();

                return $value;
            },
            function (\Throwable $reason) use ($onFinally): never {
                $onFinally();

                throw $reason;
            },
        );
    }

    // ── Blocking wait ────────────────────────────────────────────────────

    #[\Override]
    public function wait(): mixed
    {
        if ($this->state->isSettled()) {
            if ($this->state === PromiseState::Rejected) {
                \assert($this->reason !== null); // a rejected promise always carries its reason
                throw $this->reason;
            }

            /** @var TValue $value */
            $value = $this->value;

            return $value;
        }

        if ($this->loop !== null) {
            // Use the Suspension API to block-wait while the loop runs.
            // The loop drives deferred callbacks that settle this promise.
            $suspension = $this->loop->createSuspension();

            $this->then(
                static fn(mixed $value) => $suspension->resume($value),
                static fn(\Throwable $reason) => $suspension->throw($reason),
            );

            return $suspension->suspend();
        }

        // Without a loop nothing could settle a pending promise while we wait
        throw PromiseException::waitWithoutLoop();
    }

    // ── State inspection ─────────────────────────────────────────────────

    // ── Handler dispatch ─────────────────────────────────────────────────

    /**
     * Dispatches all queued handlers asynchronously.
     *
     * Callbacks are scheduled on the next event-loop tick (spec §2.2.4).
     * If no loop is available, they execute synchronously (test mode).
     */
    private function drainHandlers(): void
    {
        while ($this->handlers !== []) {
            $handler = array_shift($this->handlers);
            $callback = $this->state === PromiseState::Fulfilled
                ? $handler['onFulfilled']
                : $handler['onRejected'];
            $child = $handler['child'];

            $dispatch = function () use ($callback, $child): void {
                if ($callback === null) {
                    // Propagate settlement to child
                    if ($this->state === PromiseState::Fulfilled) {
                        $child->resolve($this->value);
                    } else {
                        \assert($this->reason !== null); // a rejected promise always carries its reason
                        $child->reject($this->reason);
                    }

                    return;
                }

                try {
                    $argument = $this->state === PromiseState::Fulfilled
                        ? $this->value
                        : $this->reason;

                    $result = $callback($argument);
                    $child->resolve($result);
                } catch (\Throwable $e) {
                    $child->reject($e);
                }
            };

            if ($this->loop !== null) {
                // §2.2.4 — async execution
                $this->loop->defer($dispatch);
            } else {
                // Synchronous fallback (testing, CLI)
                $dispatch();
            }
        }
    }

    // ── Static factories ─────────────────────────────────────────────────

    /**
     * @template T
     *
     * @param T $value
     *
     * @return self<T>
     */
    public static function resolved(mixed $value, ?EventLoop $loop = null): self
    {
        /** @var self<T> $promise */
        $promise = new self(loop: $loop);
        $promise->resolve($value);

        return $promise;
    }

    /**
     * @return self<never>
     */
    public static function rejected(\Throwable $reason, ?EventLoop $loop = null): self
    {
        /** @var self<never> $promise */
        $promise = new self(loop: $loop);
        $promise->reject($reason);

        return $promise;
    }

    /**
     * A promise fulfilled with null after $seconds. Yield it inside a coroutine
     * to wait without blocking the loop.
     *
     * @return PromiseContract<null>
     */
    public static function delay(float $seconds, EventLoop $loop): PromiseContract
    {
        /** @var Deferred<null> $deferred */
        $deferred = new Deferred($loop);
        $loop->delay($seconds, static fn() => $deferred->resolve(null));

        return $deferred->promise;
    }

    /**
     * Runs $callable on the next loop tick; the promise settles with its
     * result or its failure.
     *
     * @template TResult
     *
     * @param callable(): TResult $callable
     *
     * @return PromiseContract<TResult>
     */
    public static function defer(callable $callable, EventLoop $loop): PromiseContract
    {
        /** @var Deferred<TResult> $deferred */
        $deferred = new Deferred($loop);
        $loop->defer(static function () use ($callable, $deferred): void {
            try {
                $deferred->resolve($callable());
            } catch (\Throwable $error) {
                $deferred->reject($error);
            }
        });

        return $deferred->promise;
    }
}
