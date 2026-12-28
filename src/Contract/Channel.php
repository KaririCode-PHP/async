<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

use KaririCode\Async\Exception\ChannelMisuseException;

/**
 * A CSP-style channel between the fibers of one loop: send() hands a value
 * over, receive() takes one, close() says no more will come. Modelled on Go
 * channels.
 *
 * Null is the close signal (ADR-003): receive() returns null only once the
 * channel is closed and drained, so send() and trySend() refuse null
 * (ChannelMisuseException 3022).
 *
 * Preconditions: the waiting send() and receive() need a fiber when they
 * would wait (3023); trySend() and tryReceive() never wait. Sending on a
 * closed channel throws 3020, and so does a send() still waiting when the
 * channel closes; a value that was handed over before close() counts as
 * delivered.
 *
 * Thread-safety: one loop: its fibers may send and receive concurrently.
 *
 * Side effects: send() and receive() may suspend the calling fiber; a
 * waiting fiber is resumed through the loop's deferred callbacks, and
 * close() wakes every waiting fiber.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\BufferedChannel;
 * use KaririCode\Async\Core\Worker\FiberWorker;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $orders = new BufferedChannel($loop, capacity: 2);   // any Channel is used this way
 * $shipped = [];
 *
 * (new FiberWorker('shipping', $loop))->submit(static function () use ($orders, &$shipped): void {
 *     while (($order = $orders->receive()) !== null) {   // null once closed and drained
 *         $shipped[] = $order;
 *     }
 * });
 * $orders->send('A-1');
 * $orders->send('A-2');
 * $orders->close();
 * $loop->run();
 *
 * assert($shipped === ['A-1', 'A-2']);
 * ```
 *
 * References: ADR-002 (CSP-Style Channels); ADR-003 (Null Sentinel
 * Protocol); Go, "Channel types".
 *
 * @see https://go.dev/ref/spec#Channel_types
 *
 * @template TValue Never null: null signals a closed channel (ADR-003)
 *
 * @since 4.0.0
 *
 * @api
 */
interface Channel extends \Countable
{
    /**
     * Hand $value over, waiting (in a fiber) while the channel cannot take it.
     *
     * @param TValue $value
     *
     * @throws ChannelMisuseException closed (3020), full outside a fiber (3021), null (3022), waiting outside a fiber (3023)
     */
    public function send(mixed $value): void;

    /**
     * Take the next value, waiting (in a fiber) while there is none.
     *
     * @return TValue|null null only when the channel is closed and drained
     *
     * @throws ChannelMisuseException waiting outside a fiber (3023)
     */
    public function receive(): mixed;

    /**
     * Hand $value over only if that needs no wait.
     *
     * @param TValue $value
     *
     * @return bool false when the channel is closed or cannot take it now
     *
     * @throws ChannelMisuseException null (3022)
     */
    public function trySend(mixed $value): bool;

    /**
     * Take the next value only if one is there.
     *
     * @param TValue|null $value set on success
     */
    public function tryReceive(mixed &$value): bool;

    /** No more values; waiting receivers get null, waiting senders throw 3020. Repeated calls do nothing. */
    public function close(): void;

    public function isClosed(): bool;

    /** Whether no value is waiting to be received. */
    public function isEmpty(): bool;

    /** Values in the buffer; 0 for an unbuffered channel. */
    #[\Override]
    public function count(): int;
}
