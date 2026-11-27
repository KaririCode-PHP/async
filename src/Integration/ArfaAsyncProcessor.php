<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * ARFA ReactiveFlow integration — executes pipeline steps asynchronously.
 *
 * Wraps synchronous processor pipeline steps into promises for
 * non-blocking execution. Supports sequential and parallel step execution.
 *
 * ARFA 1.3 compliance:
 *   P1 — Immutable: input/output are immutable PayloadState snapshots.
 *   P2 — Reactive: steps compose as f₁ ∘ f₂ ∘ ... ∘ fₙ via then() chains.
 *   P5 — Observable: optional metrics recording per step.
 *
 * Side effects: schedules the steps on the event loop (defer); the steps'
 * own effects happen there.
 *
 * Example:
 *
 *     use KaririCode\Async\Integration\ArfaAsyncProcessor;
 *
 *     $processor = new ArfaAsyncProcessor($loop);
 *     $processor->executeSequential($payload, [
 *         static fn (array $data): array => normalize($data),
 *         static fn (array $data): array => enrich($data),
 *     ])->then(static fn (array $result) => store($result));
 *
 * @since 4.0.0
 */
final class ArfaAsyncProcessor
{
    public function __construct(
        private readonly EventLoop $loop,
    ) {}

    /**
     * Executes a pipeline of steps sequentially via promise chaining.
     *
     * Each step receives the previous step's output. The returned
     * promise resolves with the final step's output.
     *
     * @param mixed                    $input Initial payload
     * @param list<callable(mixed): mixed> $steps Pipeline steps
     *
     * @return PromiseContract<mixed>
     */
    public function executeSequential(mixed $input, array $steps): PromiseContract
    {
        $promise = Promise::resolved($input, $this->loop);

        foreach ($steps as $step) {
            $promise = $promise->then(function (mixed $payload) use ($step): mixed {
                return $step($payload);
            });
        }

        return $promise;
    }

    /**
     * Executes steps in parallel, collecting all results.
     *
     * Each step receives the same input independently. Resolves when
     * all steps complete, or rejects on the first failure.
     *
     * @param mixed                    $input Shared input payload
     * @param list<callable(mixed): mixed> $steps Independent steps
     *
     * @return PromiseContract<array<int|string, mixed>> results keyed by step index
     */
    public function executeParallel(mixed $input, array $steps): PromiseContract
    {
        $promises = [];

        foreach ($steps as $step) {
            /** @var Deferred<mixed> $deferred */
            $deferred = new Deferred($this->loop);

            $this->loop->defer(static function () use ($step, $input, $deferred): void {
                try {
                    $deferred->resolve($step($input));
                } catch (\Throwable $e) {
                    $deferred->reject($e);
                }
            });

            $promises[] = $deferred->promise;
        }

        return (new PromiseAggregator($this->loop))->all($promises);
    }

    /**
     * Wraps a single synchronous step into a deferred promise.
     *
     * @template TResult
     *
     * @param callable(): TResult $step
     *
     * @return PromiseContract<TResult>
     */
    public function wrapStep(callable $step): PromiseContract
    {
        /** @var Deferred<TResult> $deferred */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(static function () use ($step, $deferred): void {
            try {
                $deferred->resolve($step());
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }
}
