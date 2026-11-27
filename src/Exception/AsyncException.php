<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

/**
 * Base exception for all Async errors.
 *
 * Error code ranges:
 *   3000–3009  Async lifecycle
 *   3010–3019  Promise
 *   3020–3029  Channel
 *   3030–3039  Worker
 *   3040–3049  Task/Scheduler
 *
 * Ecosystem allocation (non-overlapping):
 *   1000–1499  AsyncPrimitives     (kariricode/async-primitives)
 *   2000–2499  EventLoop       (kariricode/eventloop)
 *   3000–3049  Async           (this package)
 *   4000–4099  Queue           (kariricode/queue)
 *   7100–7199  CircuitBreaker  (kariricode/circuit-breaker)
 *   8100–8199  EventDispatcher (kariricode/event-dispatcher)
 *   8200–8249  Observability   (kariricode/observability)
 *   8300–8399  RateLimiter     (kariricode/rate-limiter)
 *
 * @since 4.0.0
 */
abstract class AsyncException extends \RuntimeException {}
