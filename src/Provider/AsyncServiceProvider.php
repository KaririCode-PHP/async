<?php

declare(strict_types=1);

namespace KaririCode\Async\Provider;

use KaririCode\Async\Contract\Scheduler as SchedulerContract;
use KaririCode\Async\Core\Channel\BroadcastChannel;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\Async\Core\PromiseFactory;
use KaririCode\Async\Core\Scheduler\CronScheduler;
use KaririCode\Async\Core\Scheduler\TaskScheduler;
use KaririCode\Async\Core\Worker\WorkerPool;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Integration\ArfaAsyncProcessor;
use KaririCode\Async\ValueObject\AsyncConfiguration;
use KaririCode\Contract\Async\PromiseFactory as PromiseFactoryPort;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\LoopFactory;

/**
 * Binds the async services — PromiseAggregator, WorkerPool, TaskScheduler
 * (also as the Scheduler contract), CronScheduler, ArfaAsyncProcessor and
 * BroadcastChannel — as singletons on the container's EventLoop binding.
 *
 * Preconditions: bind EventLoop::class to run the services on your loop;
 * without a binding, register() adds one from LoopFactory, which the
 * application must run ($container->get(EventLoop::class)->run()). A
 * binding that resolves to anything but an EventLoop is refused when a
 * service is first resolved (InvalidConfigurationException 3002).
 *
 * Thread-safety: the services are singletons sharing one loop; register one
 * provider per container.
 *
 * Side effects: register() adds bindings to the container and resolves
 * nothing; resolving a service builds it on the loop.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Contract\Scheduler;
 * use KaririCode\Async\Core\Scheduler\TaskScheduler;
 * use KaririCode\Async\Core\Worker\WorkerPool;
 * use KaririCode\Async\Provider\AsyncServiceProvider;
 * use KaririCode\Async\ValueObject\AsyncConfiguration;
 * use KaririCode\Contract\DI\BindableContainer;
 *
 * $container = new class implements BindableContainer {
 *     private array $bindings = [];
 *     private array $instances = [];
 *
 *     public function get(string $id): mixed
 *     {
 *         return $this->instances[$id] ??= ($this->bindings[$id])($this);
 *     }
 *
 *     public function has(string $id): bool
 *     {
 *         return isset($this->bindings[$id]) || isset($this->instances[$id]);
 *     }
 *
 *     public function bind(
 *         string $abstract,
 *         callable|string|null $concrete,
 *         bool $singleton = false,
 *     ): void
 *     {
 *         $this->bindings[$abstract] = $concrete;
 *     }
 *
 *     public function instance(string $abstract, mixed $value): void
 *     {
 *         $this->instances[$abstract] = $value;
 *     }
 * };
 * (new AsyncServiceProvider(new AsyncConfiguration(maxWorkers: 8)))->register($container);
 *
 * assert($container->get(WorkerPool::class)->workerCount === 8);
 * assert($container->get(Scheduler::class) === $container->get(TaskScheduler::class));
 * ```
 *
 * References: kariricode/contract DI\ServiceProvider; ADR-006 (Waiting and
 * Errors on kariricode/eventloop 4.2); ADR-010 (the contract's promise
 * port).
 *
 * @see https://github.com/KaririCode-PHP/contract
 *
 * @since 4.0.0
 *
 * @api
 */
final class AsyncServiceProvider implements ServiceProvider
{
    public function __construct(
        private readonly AsyncConfiguration $config = new AsyncConfiguration(),
    ) {}

    /**
     * Returns an associative array of service factory callables
     * keyed by interface/class name, suitable for any PSR-11 container.
     *
     * @var array<string, callable(EventLoop): object>
     *
     * @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077)
     */
    public array $factories {
        get => [
            PromiseAggregator::class => fn(EventLoop $loop) => new PromiseAggregator($loop),

            PromiseFactory::class => fn(EventLoop $loop) => new PromiseFactory($loop),

            WorkerPool::class => fn(EventLoop $loop) => new WorkerPool(
                loop: $loop,
                workerCount: $this->config->maxWorkers,
            ),

            TaskScheduler::class => fn(EventLoop $loop) => new TaskScheduler($loop),

            CronScheduler::class => fn(EventLoop $loop) => new CronScheduler($loop),

            ArfaAsyncProcessor::class => fn(EventLoop $loop) => new ArfaAsyncProcessor($loop),

            BroadcastChannel::class => fn(EventLoop $loop) => new BroadcastChannel(
                loop: $loop,
                subscriberBufferCapacity: $this->config->broadcastBufferCapacity,
            ),
        ];
    }

    /**
     * Binds every factory of $factories as a singleton, on the container's
     * EventLoop binding, which it adds (a loop from LoopFactory) when the
     * container has none. Only binds: nothing is resolved here.
     */
    #[\Override]
    public function register(BindableContainer $container): void
    {
        if (!$container->has(EventLoop::class)) {
            // The services schedule work on this loop, so the application must be able to reach and run it
            $container->bind(abstract: EventLoop::class, concrete: static fn(): EventLoop => LoopFactory::create(), singleton: true);
        }

        foreach ($this->factories as $id => $factory) {
            $container->bind(
                abstract: $id,
                concrete: fn(BindableContainer $c): object => $factory($this->loop($c)),
                singleton: true,
            );
        }

        // The contract resolves the class binding, the singleton: one scheduler for both
        $container->bind(SchedulerContract::class, fn(BindableContainer $c): object => $this->scheduler($c));

        // kariricode/contract's promise port resolves the factory on the same loop (ADR-010)
        $container->bind(PromiseFactoryPort::class, static fn(BindableContainer $c): mixed => $c->get(PromiseFactory::class));
    }

    #[\Override]
    public function boot(): void {}

    private function scheduler(BindableContainer $container): TaskScheduler
    {
        $scheduler = $container->get(TaskScheduler::class);

        if (!$scheduler instanceof TaskScheduler) {
            throw InvalidSettingException::taskSchedulerBinding();
        }

        return $scheduler;
    }

    /**
     * The container's EventLoop binding, which register() makes sure exists;
     * never a process-wide loop (§12) and never one the application cannot
     * reach to run.
     */
    private function loop(BindableContainer $container): EventLoop
    {
        $loop = $container->get(EventLoop::class);

        if (!$loop instanceof EventLoop) {
            throw InvalidSettingException::eventLoopBinding();
        }

        return $loop;
    }
}
