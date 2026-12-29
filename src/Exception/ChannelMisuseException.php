<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

// ── Exception: ChannelMisuseException ────────────────────────────────
// A channel used against its rules (codes 3020–3023).
// ─────────────────────────────────────────────────────────────────────

/**
 * A channel used against its rules: a value sent on a closed channel, null
 * sent, a send that would wait on a full buffer, or any wait outside a
 * fiber. As in Go, bugs in the protocol between the parties, not
 * conditions to retry.
 *
 * Implemented by the final failures ChannelClosedException (AS_3020),
 * ChannelFullException (AS_3021), NullSentException (AS_3022),
 * OutsideFiberException (AS_3023). Since 6.0.0 it is an interface: each
 * failure is its own final class (ADR-011), and a catch of this name keeps
 * working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\UnbufferedChannel;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\ChannelMisuseException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $channel = new UnbufferedChannel(LoopFactory::create());
 *
 * try {
 *     $channel->receive();
 * } catch (ChannelMisuseException $refused) {
 *     assert($refused->errorCode === AsCode::OutsideFiber);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002; ADR-003; KaririCode Specification 4.8.1 §8.4;
 * ADR-005, ADR-011.
 *
 * @see https://go.dev/ref/spec#Close
 *
 * @api
 */
interface ChannelMisuseException extends AsyncException {}
