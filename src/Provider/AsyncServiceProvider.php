<?php

declare(strict_types=1);

namespace KaririCode\Async\Provider;

use KaririCode\Async\Channel\BroadcastChannel;
use KaririCode\Async\Contract\Scheduler as SchedulerContract;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\Async\Integration\ArfaAsyncProcessor;
use KaririCode\Async\Scheduler\CronScheduler;
use KaririCode\Async\Scheduler\TaskScheduler;
use KaririCode\Async\ValueObject\AsyncConfiguration;
use KaririCode\Async\Worker\WorkerPool;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\LoopFactory;

/**
 * Registers Async component services in the DI container.
 *
 * Expects EventLoop to already be registered by EventLoop's own provider.
 *
 * Preconditions: bind EventLoop::class before the services are resolved to
 * run them on your loop; otherwise register() binds one from LoopFactory,
 * which the application must run ($container->get(EventLoop::class)->run()).
 *
 * Thread-safety: the services are singletons sharing one loop; register one
 * provider per container.
 *
 * Example:
 *
 *     use KaririCode\EventLoop\Contract\EventLoop;
 *     use KaririCode\Async\Provider\AsyncServiceProvider;
 *     use KaririCode\Async\ValueObject\AsyncConfiguration;
 *
 *     $container->instance(EventLoop::class, $loop); // without it, the provider creates a loop of its own
 *     (new AsyncServiceProvider(new AsyncConfiguration(maxWorkers: 8)))->register($container);
 *
 * @since 4.0.0
 */
final class AsyncServiceProvider implements ServiceProvider
{
    private ?EventLoop $fallbackLoop = null;

    public function __construct(
        private readonly AsyncConfiguration $config = new AsyncConfiguration(),
    ) {}

    /**
     * Returns an associative array of service factory callables
     * keyed by interface/class name, suitable for any PSR-11 container.
     *
     * @var array<string, callable(EventLoop): object>
     *
     * @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored
     */
    public array $factories {
        get => [
            PromiseAggregator::class => fn(EventLoop $loop) => new PromiseAggregator($loop),

            WorkerPool::class => fn(EventLoop $loop) => new WorkerPool(
                loop: $loop,
                workerCount: $this->config->maxWorkers,
            ),

            SchedulerContract::class => fn(EventLoop $loop) => new TaskScheduler($loop),
            TaskScheduler::class => fn(EventLoop $loop) => new TaskScheduler($loop),

            CronScheduler::class => fn(EventLoop $loop) => new CronScheduler($loop),

            ArfaAsyncProcessor::class => fn(EventLoop $loop) => new ArfaAsyncProcessor($loop),

            BroadcastChannel::class => fn(EventLoop $loop) => new BroadcastChannel(
                loop: $loop,
                subscriberBufferCapacity: max(1, $this->config->defaultChannelBuffer ?: 64),
            ),
        ];
    }

    /**
     * Binds every factory of getFactories() as a singleton. Each one runs on
     * the container's EventLoop binding when there is one, else on a loop
     * this provider creates once. Only binds: nothing is resolved here.
     */
    #[\Override]
    public function register(BindableContainer $container): void
    {
        if (!$container->has(EventLoop::class)) {
            // The services schedule work on this loop, so the application must be able to reach and run it
            $container->bind(EventLoop::class, static fn(): EventLoop => LoopFactory::create(), singleton: true);
        }

        foreach ($this->factories as $id => $factory) {
            $container->bind(
                $id,
                fn(BindableContainer $c): object => $factory($this->loop($c)),
                singleton: true,
            );
        }
    }

    #[\Override]
    public function boot(): void {}

    /**
     * The container's EventLoop binding, or one loop this provider creates
     * and shares among its services; never a process-wide loop (§12).
     */
    private function loop(BindableContainer $container): EventLoop
    {
        return $container->has(EventLoop::class)
            ? $this->asLoop($container->get(EventLoop::class))
            : $this->fallbackLoop ??= LoopFactory::create();
    }

    private function asLoop(mixed $candidate): EventLoop
    {
        return $candidate instanceof EventLoop ? $candidate : $this->fallbackLoop ??= LoopFactory::create();
    }
}
