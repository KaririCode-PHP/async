<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Coroutine;

use KaririCode\Async\Contract\Awaitable;
use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Wraps a generator function as an Awaitable, so one coroutine can yield
 * another and wait for its result.
 *
 * Preconditions: each toPromise() runs the factory again — a second call
 * starts a second run — so call it once and share the promise; the factory
 * must return a Generator.
 *
 * Thread-safety: runs on the loop it was given.
 *
 * Side effects: toPromise() starts the coroutine through AsyncRunner.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Coroutine\AsyncRunner;
 * use KaririCode\Async\Core\Coroutine\GeneratorCoroutine;
 * use KaririCode\Async\Core\Promise;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $customerName = static fn (int $id): GeneratorCoroutine => new GeneratorCoroutine(
 *     static function () use ($id, $loop): Generator {
 *         $row = yield Promise::resolved(['id' => $id, 'name' => 'Ana'], $loop);
 *
 *         return $row['name'];
 *     },
 *     $loop,
 * );
 *
 * $greeting = AsyncRunner::run(static function () use ($customerName): Generator {
 *     return 'Hello, ' . yield $customerName(42);   // waits for the inner coroutine
 * }, $loop)->wait();
 *
 * assert($greeting === 'Hello, Ana');
 * ```
 *
 * References: ADR-001 (Independent Promise/A+ Implementation).
 *
 * @see https://www.php.net/manual/en/language.generators.php
 *
 * @template TValue
 *
 * @implements Awaitable<TValue>
 *
 * @since 4.0.0
 *
 * @api
 */
final class GeneratorCoroutine implements Awaitable
{
    /** @var callable(): \Generator */
    private $factory;

    private ?EventLoop $loop;

    /**
     * @param callable(): \Generator $factory
     */
    public function __construct(callable $factory, ?EventLoop $loop = null)
    {
        $this->factory = $factory;
        $this->loop = $loop;
    }

    #[\Override]
    public function toPromise(): PromiseContract
    {
        /** @var PromiseContract<TValue> $promise AsyncRunner::run() resolves with whatever a coroutine returns, which no analyser can type; the caller declares it as TValue (E-077). */
        $promise = AsyncRunner::run($this->factory, $this->loop);

        return $promise;
    }
}
