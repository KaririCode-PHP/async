<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\ManualCircuitBreaker;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Runs operations, synchronous or returning a promise, under a circuit
 * breaker of kariricode/contract: the asynchronous consumer of
 * ManualCircuitBreaker. Any object with a then() method counts as a promise.
 *
 * The breaker cannot wrap an asynchronous call, so the bridge follows the
 * permit protocol: acquire before the operation starts, then settle the
 * permit exactly once when the outcome is known — success when the value
 * (or the returned promise) fulfils, failure when it throws or rejects, and
 * failure when the timeout fires first. A rejected admission rejects the
 * promise with the breaker's CallNotPermittedException, whose
 * retryAfterSeconds a retry policy can honour; the operation does not run.
 *
 * Preconditions: timeouts are finite and above 0 (3002), checked before a
 * permit is taken, so a refused call never leaves a permit unsettled. A
 * timeout rejects with kariricode/async-primitives' TimeoutException; the
 * operation itself is not interrupted. An operation that blocks the loop
 * cannot time out: its result is recorded as a success when it returns.
 *
 * Thread-safety: one loop, one thread; outcomes arriving after the timeout
 * are dropped, never recorded twice.
 *
 * Side effects: schedules a timer and a deferred callback on the loop and
 * records outcomes on the breaker. When the breaker throws as it records, the
 * promise settles all the same, and the exception goes to the loop's error
 * handler, or out of run().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Integration\CircuitBreakerBridge;
 * use KaririCode\Contract\Resilience\CallPermit;
 * use KaririCode\Contract\Resilience\ManualCircuitBreaker;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * // stands in for the breaker of kariricode/circuit-breaker
 * $breaker = new class implements ManualCircuitBreaker {
 *     public int $successes = 0;
 *
 *     public function acquirePermit(): CallPermit { return new class implements CallPermit {}; }
 *     public function tryAcquirePermit(): ?CallPermit { return $this->acquirePermit(); }
 *     public function recordSuccess(CallPermit $permit): void { ++$this->successes; }
 *     public function recordFailure(CallPermit $permit, Throwable $error): void {}
 *     public function releasePermit(CallPermit $permit): void {}
 *     public function execute(callable $operation): mixed { return $operation(); }
 *     public function isOpen(): bool { return false; }
 * };
 * $bridge = new CircuitBreakerBridge($breaker, LoopFactory::create(), defaultTimeoutSeconds: 2.0);
 *
 * assert($bridge->execute(static fn (): float => 5.4)->wait() === 5.4);
 * assert($breaker->successes === 1);
 * ```
 *
 * References: kariricode/contract ADR-004 (ManualCircuitBreaker); ADR-004
 * (Fiber-Based Worker Pool) for the loop's ownership of outcomes.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @since 4.2.0
 *
 * @api
 */
final class CircuitBreakerBridge
{
    public function __construct(
        private readonly ManualCircuitBreaker $breaker,
        private readonly EventLoop $loop,
        private readonly float $defaultTimeoutSeconds = 5.0,
    ) {
        self::checkTimeout($defaultTimeoutSeconds);
    }

    /**
     * @return PromiseContract<mixed> settles with the operation's outcome, the
     *                                breaker's rejection, or a TimeoutException
     */
    public function execute(callable $operation, ?float $timeoutSeconds = null): PromiseContract
    {
        $timeout = $timeoutSeconds ?? $this->defaultTimeoutSeconds;
        self::checkTimeout($timeout); // before a permit is taken, or the permit would be lost

        $deferred = new Deferred($this->loop);

        try {
            $permit = $this->breaker->acquirePermit();
        } catch (CallNotPermittedException $rejection) {
            $deferred->reject($rejection);

            return $deferred->promise;
        }

        $settled = false;
        $timerId = null;

        // Record on the breaker and settle the promise, once, whichever outcome comes first. The breaker records in a
        // microtask, outside a promise handler that may call this: what it throws goes to the loop, and the promise settles
        $succeed = function (mixed $value) use (&$settled, &$timerId, $permit, $deferred): void {
            if ($this->claim($settled, $timerId)) {
                $this->loop->queue(fn() => $this->breaker->recordSuccess($permit));
                $deferred->resolve($value);
            }
        };
        $fail = function (\Throwable $error) use (&$settled, &$timerId, $permit, $deferred): void {
            if ($this->claim($settled, $timerId)) {
                $this->loop->queue(fn() => $this->breaker->recordFailure($permit, $error));
                $deferred->reject($error);
            }
        };

        $timerId = $this->loop->delay($timeout, static function () use ($fail, $timeout): void {
            $fail(TimeoutException::exceeded($timeout, 'circuit breaker operation'));
        });

        $this->loop->defer(function () use ($operation, $succeed, $fail, &$settled): void {
            if ($settled) {
                return;
            }

            try {
                /** @var mixed $result a value, or a promise of one; Psalm reports a mixed assignment that no @var declares (E-077). */
                $result = $operation();
            } catch (\Throwable $error) {
                $fail($error);

                return;
            }

            if (\is_object($result) && method_exists($result, 'then')) {
                // The outcome is the promise's, not the act of returning it; one of another library is adopted
                $promise = $result instanceof PromiseContract ? $result : Promise::resolved($result, $this->loop);
                $promise->then($succeed, $fail);

                return;
            }

            $succeed($result);
        });

        return $deferred->promise;
    }

    /** Advisory, without side effect: admission is decided by the permit. */
    public function isOpen(): bool
    {
        return $this->breaker->isOpen();
    }

    private static function checkTimeout(float $seconds): void
    {
        if (!($seconds > 0.0 && is_finite($seconds))) {
            throw InvalidSettingException::notPositiveSeconds('timeoutSeconds');
        }
    }

    private function claim(bool &$settled, ?string $timerId): bool
    {
        if ($settled) {
            return false; // a late outcome after the timeout, or the timeout after an outcome
        }

        $settled = true;

        if ($timerId !== null) {
            $this->loop->cancel($timerId);
        }

        return true;
    }
}
