<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\PromiseMisuseException;
use KaririCode\Async\Exception\ResolvedWithItselfException;
use KaririCode\Async\Exception\WaitWithoutLoopException;
use KaririCode\Contract\Async\Promise as PromisePort;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Stands for a result that arrives later, so code can chain what comes next
 * or wait for it. It implements Promises/A+: settling follows the
 * resolution procedure (§2.3): resolving with itself rejects with
 * PromiseMisuseException (3012), another promise or a thenable is adopted,
 * any other value fulfils. Handlers run in deferred callbacks (§2.2.4), so
 * they run after the current code even when the promise is already
 * settled.
 *
 * Preconditions: the first resolve() or reject() decides, and later ones are
 * ignored, also while the promise that it was resolved with is still pending
 * (§2.3.2.1). Handlers are deferred to
 * the loop, or run synchronously without one; a pending promise keeps all of
 * them. wait() follows the contract: a fiber parks, {main} runs the loop (not
 * from inside a loop callback), and without a loop a pending promise cannot be
 * waited for (3015). A rejection nobody handles is dropped silently.
 *
 * Thread-safety: bound to one loop: settle it and wait() on it from that
 * loop's fibers.
 *
 * Side effects: settling defers the handlers to the event loop, or runs them
 * at once without a loop; wait() suspends the current fiber, or runs the
 * loop from the main context, until the promise settles. The loop resumes the
 * fiber, so an exception that leaves it afterwards goes to the loop's error
 * handler, or out of run().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Promise;
 * use KaririCode\Async\Enum\PromiseState;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $order = new Promise(static function (callable $resolve): void {
 *     $resolve(21);
 * }, $loop);
 *
 * $doubled = $order->then(static fn (int $value): int => $value * 2);
 *
 * assert($doubled->state === PromiseState::Pending);   // handlers run later, on the loop
 * assert($doubled->wait() === 42);
 * ```
 *
 * References: ADR-001 (Independent Promise/A+ Implementation); ADR-006
 * (Waiting and Errors on kariricode/eventloop 4.2); ADR-010 (the
 * contract's promise port); Promises/A+.
 *
 * @see https://promisesaplus.com/
 *
 * @template TValue
 *
 * @implements PromiseContract<TValue>
 *
 * @since 4.0.0
 *
 * @api
 */
final class Promise implements PromiseContract
{
    public private(set) PromiseState $state = PromiseState::Pending;

    /** @var TValue|null */
    private mixed $value = null;

    private ?\Throwable $reason = null;

    /** Whether resolve() or reject() was called: the outcome can still be pending, with the promise that decides it. */
    private bool $decided = false;

    /**
     * First in, first out without renumbering on each dequeue (KC-PERF-003).
     *
     * @var \SplQueue<array{onFulfilled: ?callable, onRejected: ?callable, child: self<mixed>}>
     */
    private readonly \SplQueue $handlers;

    private ?EventLoop $loop;

    /**
     * @param (callable(callable(TValue): void, callable(\Throwable): void): void)|null $executor
     * @param EventLoop|null $loop  Without one, handlers run synchronously when the promise
     *                             settles and wait() cannot block.
     */
    public function __construct(?callable $executor = null, ?EventLoop $loop = null)
    {
        $this->loop = $loop;
        $this->handlers = new \SplQueue();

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
     * Promises/A+ §2.3 accepts any value: a promise or thenable is
     * adopted, anything else fulfils this promise. The caller vouches that
     * what finally fulfils it is a TValue; the language cannot check it.
     *
     * @param mixed $value a TValue, a promise of one, or a thenable
     */
    public function resolve(mixed $value): void
    {
        if (!$this->decided) {
            $this->decided = true;
            $this->follow($value);
        }
    }

    public function reject(\Throwable $reason): void
    {
        if (!$this->decided) {
            $this->decided = true;
            $this->fail($reason);
        }
    }

    /** The resolution procedure, also for what an adopted promise fulfils with. */
    private function follow(mixed $value): void
    {
        if ($value === $this) {
            $this->fail(ResolvedWithItselfException::sameObject()); // §2.3.1
        } elseif ($value instanceof self) {
            $value->then($this->follow(...), $this->fail(...)); // §2.3.2: adopt its state
        } elseif (\is_object($value) && method_exists($value, 'then') && \is_callable([$value, 'then'])) {
            $this->adoptThenable($value->then(...)); // §2.3.3; a then() that is private makes no promise
        } else {
            $this->fulfill($value); // §2.3.4
        }
    }

    /**
     * Promises/A+ §2.3.3: calls the thenable's then() with two callbacks of
     * which only the first call counts — a fulfilment that adopts a promise still pending
     * included — and rejects with what then() throws unless a callback came
     * first.
     */
    private function adoptThenable(\Closure $then): void
    {
        $first = true;
        // A closure, not fn(): both callbacks must share $first by reference
        $once = static function (\Closure $settle) use (&$first): \Closure {
            return static function (mixed $outcome) use (&$first, $settle): void {
                if ($first) {
                    $first = false;
                    $settle($outcome);
                }
            };
        };
        $reject = $once($this->fail(...));

        try {
            $then($once($this->follow(...)), $reject);
        } catch (\Throwable $e) {
            $reject($e);
        }
    }

    /**
     * @param mixed $value a plain value: what resolve() was given, adopted or not
     */
    private function fulfill(mixed $value): void
    {
        /** @var TValue $value PHP erases templates, so nothing at run time can check the value against TValue; the caller of resolve() vouches for it (E-077). */
        $this->state = PromiseState::Fulfilled;
        $this->value = $value;
        $this->drainHandlers();
    }

    private function fail(\Throwable $reason): void
    {
        $this->state = PromiseState::Rejected;
        $this->reason = $reason;
        $this->drainHandlers();
    }

    // ── Chaining (spec §2.2) ─────────────────────────────────────────────

    /**
     * @template TNext
     *
     * @param (callable(TValue): (TNext|PromisePort<TNext>))|null $onFulfilled
     * @param (callable(\Throwable): (TNext|PromisePort<TNext>))|null $onRejected
     *
     * @return PromiseContract<TNext>
     */
    #[\Override]
    public function then(?callable $onFulfilled = null, ?callable $onRejected = null): PromiseContract
    {
        /** @var self<TNext> $child PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $child = new self(loop: $this->loop);

        $this->handlers->enqueue([
            'onFulfilled' => $onFulfilled,
            'onRejected' => $onRejected,
            'child' => $child,
        ]);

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
        if ($this->state === PromiseState::Pending) {
            $this->suspendUntilSettled();
        }

        if ($this->reason !== null) {
            throw $this->reason; // rejected
        }

        /** @var TValue $value the analysers do not tie the value to the state: a fulfilled promise holds a TValue (E-077). */
        $value = $this->value;

        return $value;
    }

    /**
     * Parks the fiber, or runs the loop in {main}, until the promise settles.
     *
     * The handler resumes the wait in a microtask, right after itself: inside the handler, what the resumed
     * fiber throws would reject the handler's own promise, which nobody holds, instead of reaching the loop.
     */
    private function suspendUntilSettled(): void
    {
        $loop = $this->loop ?? throw WaitWithoutLoopException::pending(); // nothing could settle it while we wait
        $suspension = $loop->createSuspension();
        $waiting = $suspension->isPending();
        $resume = static function () use ($suspension, &$waiting): void {
            if ($waiting) { // not when the wait ended without the promise, as it does when the loop stops (2003)
                $suspension->resume();
            }
        };
        $settled = static function () use ($loop, $resume): void {
            $loop->queue($resume);
        };
        $this->then($settled, $settled);

        try {
            $suspension->suspend();
        } finally {
            $waiting = false;
        }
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
        while (!$this->handlers->isEmpty()) {
            $handler = $this->handlers->dequeue();
            $fulfilled = $this->state === PromiseState::Fulfilled;
            $callback = $fulfilled ? $handler['onFulfilled'] : $handler['onRejected'];
            $child = $handler['child'];

            $dispatch = function () use ($fulfilled, $callback, $child): void {
                if ($callback !== null) {
                    self::settleWithHandler(child: $child, handler: $callback, outcome: $fulfilled ? $this->value : $this->reason);
                } elseif ($this->reason !== null) {
                    $child->reject($this->reason); // no handler for a rejection: the child rejects alike
                } else {
                    $child->resolve($this->value); // no handler for a fulfilment: the child fulfils alike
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

    /**
     * §2.2.7: the child resolves with what the handler returns, or rejects
     * with what it throws.
     *
     * @param self<mixed> $child
     */
    private static function settleWithHandler(self $child, callable $handler, mixed $outcome): void
    {
        try {
            $child->resolve($handler($outcome));
        } catch (\Throwable $e) {
            $child->reject($e);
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
        /** @var self<T> $promise PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $promise = new self(loop: $loop);
        $promise->resolve($value);

        return $promise;
    }

    /**
     * @return self<never>
     */
    public static function rejected(\Throwable $reason, ?EventLoop $loop = null): self
    {
        /** @var self<never> $promise PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
        /** @var Deferred<null> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
        /** @var Deferred<TResult> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
