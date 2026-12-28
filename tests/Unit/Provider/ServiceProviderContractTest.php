<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Provider;

use KaririCode\Async\Contract\Scheduler;
use KaririCode\Async\Core\Channel\BroadcastChannel;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\Async\Core\PromiseFactory;
use KaririCode\Async\Core\Scheduler\TaskScheduler;
use KaririCode\Async\Core\Worker\WorkerPool;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Provider\AsyncServiceProvider;
use KaririCode\Async\Tests\Fixture\ArrayContainer;
use KaririCode\Async\ValueObject\AsyncConfiguration;
use KaririCode\Contract\Async\PromiseFactory as PromiseFactoryPort;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AsyncServiceProvider::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PromiseFactory::class)]
#[CoversClass(AsyncConfiguration::class)]
#[CoversClass(InvalidSettingException::class)]
final class ServiceProviderContractTest extends TestCase
{
    #[Test]
    public function implementsTheContractProvider(): void
    {
        self::assertInstanceOf(ServiceProvider::class, new AsyncServiceProvider());
    }

    #[Test]
    public function registerBindsEveryFactoryWithoutResolving(): void
    {
        $container = new ArrayContainer();
        $provider = new AsyncServiceProvider();

        $provider->register($container);

        self::assertSame(0, $container->resolutions);
        foreach (array_keys($provider->factories) as $id) {
            self::assertTrue($container->has($id), $id);
        }
    }

    #[Test]
    public function servicesAreSingletonsOnTheContainersLoop(): void
    {
        $container = new ArrayContainer();
        $loop = new LoopDriver();
        $container->instance(EventLoop::class, $loop);
        (new AsyncServiceProvider())->register($container);

        $aggregator = $container->get(PromiseAggregator::class);
        // the aggregator, then the EventLoop binding it was built on
        self::assertSame(2, $container->resolutions);

        self::assertInstanceOf(PromiseAggregator::class, $aggregator);
        self::assertSame($aggregator, $container->get(PromiseAggregator::class));
        self::assertInstanceOf(TaskScheduler::class, $container->get(TaskScheduler::class));
    }

    #[Test]
    public function withoutABoundLoopItBindsOneTheApplicationCanRun(): void
    {
        $container = new ArrayContainer();
        (new AsyncServiceProvider())->register($container);

        self::assertTrue($container->has(EventLoop::class));
        $loop = $container->get(EventLoop::class);
        self::assertInstanceOf(EventLoop::class, $loop);
        self::assertSame($loop, $container->get(EventLoop::class));
        self::assertInstanceOf(PromiseAggregator::class, $container->get(PromiseAggregator::class));
    }

    #[Test]
    public function theSchedulerContractResolvesToTheSameScheduler(): void
    {
        $container = new ArrayContainer();
        $container->instance(EventLoop::class, new LoopDriver());
        (new AsyncServiceProvider())->register($container);

        self::assertSame($container->get(TaskScheduler::class), $container->get(Scheduler::class));
    }

    #[Test]
    public function theContractsPromisePortResolvesToTheFactoryOnTheLoop(): void
    {
        $container = new ArrayContainer();
        $container->instance(EventLoop::class, new LoopDriver());
        (new AsyncServiceProvider())->register($container);

        $promises = $container->get(PromiseFactoryPort::class);

        self::assertInstanceOf(PromiseFactory::class, $promises);
        self::assertSame($container->get(PromiseFactory::class), $promises);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aBindingThatIsNotAnEventLoopIsRefused(): void
    {
        $container = new ArrayContainer();
        $container->instance(EventLoop::class, new \stdClass());
        (new AsyncServiceProvider())->register($container);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(3002);
        $container->get(PromiseAggregator::class);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aTaskSchedulerBindingThatIsNotOneIsRefused(): void
    {
        $container = new ArrayContainer();
        $container->instance(EventLoop::class, new LoopDriver());
        (new AsyncServiceProvider())->register($container);
        $container->instance(TaskScheduler::class, new \stdClass());

        $this->expectException(InvalidConfigurationException::class);
        $container->get(Scheduler::class);
    }

    #[Test]
    public function theConfigurationReachesTheServices(): void
    {
        $container = new ArrayContainer();
        $container->instance(EventLoop::class, new LoopDriver());
        (new AsyncServiceProvider(new AsyncConfiguration(maxWorkers: 3, broadcastBufferCapacity: 1)))->register($container);

        $pool = $container->get(WorkerPool::class);
        self::assertInstanceOf(WorkerPool::class, $pool);
        self::assertSame(3, $pool->workerCount);

        $broadcast = $container->get(BroadcastChannel::class);
        self::assertInstanceOf(BroadcastChannel::class, $broadcast);
        self::assertSame(1, $broadcast->subscribe()->capacity);
    }

    #[Test]
    public function bootDoesNothing(): void
    {
        $container = new ArrayContainer();
        $provider = new AsyncServiceProvider();
        $provider->register($container);
        $provider->boot();

        self::assertSame(0, $container->resolutions);
    }

    #[Test]
    public function theDefaultConfigurationIsFourWorkersAndBuffersOf64(): void
    {
        $configuration = new AsyncConfiguration();

        self::assertSame([4, 64], [$configuration->maxWorkers, $configuration->broadcastBufferCapacity]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aConfigurationCountBelowOneIsRefused(): void
    {
        foreach ([['maxWorkers' => 0], ['broadcastBufferCapacity' => 0]] as $arguments) {
            try {
                new AsyncConfiguration(...$arguments);
                self::fail((string) array_key_first($arguments));
            } catch (InvalidConfigurationException $e) {
                self::assertSame(3002, $e->getCode());
            }
        }
    }
}
