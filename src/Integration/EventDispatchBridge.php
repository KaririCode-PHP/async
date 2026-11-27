<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Async bridge for PSR-14 event dispatching.
 *
 * Wraps synchronous event dispatch in a deferred promise so listeners
 * execute on the next loop tick without blocking the current context.
 *
 * Side effects: dispatches the event to the PSR-14 dispatcher on the loop's
 * next tick; listeners run there.
 *
 * Example:
 *
 *     use KaririCode\Async\Integration\EventDispatchBridge;
 *
 *     $events = new EventDispatchBridge($psr14Dispatcher, $loop);
 *     $events->dispatchAsync(new OrderPlaced($orderId))->then(static fn (object $event) => print "dispatched\n");
 *
 * @since 4.0.0
 */
final class EventDispatchBridge
{
    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly EventLoop $loop,
    ) {}

    /**
     * Dispatches an event asynchronously.
     *
     * @template TEvent of object
     *
     * @param TEvent $event
     *
     * @return PromiseContract<TEvent>
     */
    public function dispatchAsync(object $event): PromiseContract
    {
        /** @var Deferred<TEvent> $deferred */
        $deferred = new Deferred($this->loop);

        $this->loop->defer(function () use ($event, $deferred): void {
            try {
                $result = $this->dispatcher->dispatch($event);
                $deferred->resolve($result);
            } catch (\Throwable $e) {
                $deferred->reject($e);
            }
        });

        return $deferred->promise;
    }
}
