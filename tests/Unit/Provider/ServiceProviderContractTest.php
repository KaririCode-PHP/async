<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Provider;

use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\Async\Provider\AsyncServiceProvider;
use KaririCode\Async\Scheduler\TaskScheduler;
use KaririCode\Async\Tests\Fixture\ArrayContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\TestCase;

final class ServiceProviderContractTest extends TestCase
{
    public function testImplementsTheContractProvider(): void
    {
        self::assertInstanceOf(ServiceProvider::class, new AsyncServiceProvider());
    }

    public function testRegisterBindsEveryFactoryWithoutResolving(): void
    {
        $container = new ArrayContainer();
        $provider = new AsyncServiceProvider();

        $provider->register($container);

        self::assertSame(0, $container->resolutions);
        foreach (array_keys($provider->factories) as $id) {
            self::assertTrue($container->has($id), $id);
        }
    }

    public function testServicesAreSingletonsOnTheContainersLoop(): void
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

    public function testWithoutABoundLoopItBindsOneTheApplicationCanRun(): void
    {
        $container = new ArrayContainer();
        (new AsyncServiceProvider())->register($container);

        self::assertTrue($container->has(EventLoop::class));
        $loop = $container->get(EventLoop::class);
        self::assertInstanceOf(EventLoop::class, $loop);
        self::assertSame($loop, $container->get(EventLoop::class));
        self::assertInstanceOf(PromiseAggregator::class, $container->get(PromiseAggregator::class));
    }
}
