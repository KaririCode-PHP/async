<?php

declare(strict_types=1);

namespace KaririCode\Async\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Dispatches a PSR-14 event in a deferred callback and returns a promise
 * of the dispatched event, so a caller on the loop hands the dispatch over
 * instead of running the listeners inline.
 *
 * Preconditions: the event is any object (PSR-14); the listeners still run
 * synchronously, one after another, on the later tick; a listener that
 * throws rejects the promise.
 *
 * Thread-safety: one loop; the listeners run in its callbacks.
 *
 * Side effects: dispatches the event to the PSR-14 dispatcher on the loop's
 * next tick; listeners run there.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a PSR-14 dispatcher; psr/event-dispatcher is only a suggested package
 * use KaririCode\Async\Integration\EventDispatchBridge;
 *
 * final class OrderPlaced {}
 *
 * $events = new EventDispatchBridge($psr14Dispatcher, $loop);
 *
 * $events->dispatchAsync(new OrderPlaced())
 *     ->then(static fn (object $event) => print "dispatched\n");
 * $loop->run();
 * ```
 *
 * References: PSR-14; ADR-008 (Optional PSR Integrations).
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @since 4.0.0
 *
 * @api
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
        /** @var Deferred<TEvent> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
