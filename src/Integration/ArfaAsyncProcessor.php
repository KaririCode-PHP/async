<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Runs the steps of an ARFA pipeline as promises: one after another, each
 * receiving the previous output, or side by side on the same input.
 *
 * ARFA 1.3: P1 (each step receives a value and returns a new one), P2 (the
 * steps compose through then()).
 *
 * Preconditions: steps are callables of one argument; a step that throws
 * rejects the result, and in executeSequential() the later steps do not
 * run. executeParallel() keeps the steps' order in its result.
 *
 * Thread-safety: one loop; the steps run in its callbacks.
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
 * References: ARFA 1.3 P1 and P2; ADR-001 (Independent Promise/A+
 * Implementation).
 *
 * @see https://github.com/KaririCode-PHP/async
 *
 * @since 4.0.0
 *
 * @api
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
     * Each step's parameter is the previous step's return type, a chain no
     * single type can state, so the steps are plain callables and the
     * result is mixed.
     *
     * @param mixed          $input Initial payload
     * @param list<callable> $steps Pipeline steps, called with one argument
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
     * @template TInput
     * @template TResult
     *
     * @param TInput                          $input Shared input payload
     * @param list<callable(TInput): TResult> $steps Independent steps
     *
     * @return PromiseContract<array<int|string, TResult>> results keyed by step index
     */
    public function executeParallel(mixed $input, array $steps): PromiseContract
    {
        $promises = [];

        foreach ($steps as $step) {
            /** @var Deferred<TResult> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
        /** @var Deferred<TResult> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
