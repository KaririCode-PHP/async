# SPEC-002: Promise/A+ Compliance

## 1. Scope

This specification defines how `KaririCode\Async\Core\Promise` implements
the Promises/A+ 1.1 specification, adapted for PHP's type system and
the KaririCode EventLoop.

## 2. State Machine (§2.1)

```
         resolve(value)         reject(reason)
Pending ──────────────► Fulfilled    Pending ────────────► Rejected
                         (terminal)                        (terminal)
```

- A promise MUST be in exactly one state: Pending, Fulfilled, or Rejected.
- Once Fulfilled or Rejected, the state MUST NOT change (enforced by
  early-return guard in `resolve()` and `reject()`).

## 3. The `then` Method (§2.2)

```php
$child = $promise->then(?callable $onFulfilled, ?callable $onRejected): Promise;
```

- `then()` MUST return a new promise (`$child`).
- If `$onFulfilled` is callable and `$promise` fulfills, `$child` is resolved
  with the return value of `$onFulfilled($value)`.
- If `$onRejected` is callable and `$promise` rejects, `$child` is resolved
  with the return value of `$onRejected($reason)`.
- If the handler is null, the settlement propagates unchanged to `$child`.
- If a handler throws, `$child` is rejected with that exception.

### 3.1 Async Execution (§2.2.4)

When an EventLoop is available, handlers execute on the next tick via
`$loop->defer($dispatch)`. Without a loop (test/CLI mode), handlers
execute synchronously during `drainHandlers()`.

## 4. Resolution Procedure (§2.3)

`resolve(mixed $value)` follows this decision tree:

### §2.3.1 — Self-reference
If `$value === $this`, reject with `PromiseException::resolutionCycle()`.

### §2.3.2 — Promise adoption
If `$value instanceof PromiseContract`, call `$value->then()` to adopt
its eventual state. Supports multi-level adoption (promise of promise
of promise → deep unwrap).

### §2.3.3 — Thenable interop
If `$value` is an object with a `then()` method (but not a Promise),
call `$value->then($resolve, $reject)` once. A `$called` guard prevents
double settlement if the thenable invokes both callbacks.

### §2.3.4 — Plain value
Otherwise, fulfill with `$value` directly.

## 5. Aggregators (PromiseAggregator)

| Method        | Semantics                                          |
|---------------|----------------------------------------------------|
| `all()`       | Resolves when ALL fulfill; rejects on FIRST reject |
| `race()`      | Settles with FIRST to settle (fulfill or reject)   |
| `any()`       | Resolves with FIRST fulfillment; rejects when ALL  |
|               | reject (AggregateException carries all reasons)    |
| `allSettled()` | Resolves when ALL settle, regardless of outcome   |

Edge cases:
- `all([])` → resolves with `[]`
- `race([])` → returns perpetually pending promise
- `any([])` → rejects with unhandled rejection error

## 6. Deferred Pattern

`Deferred<T>` separates the settlement API from the consumer API:

```php
$deferred = new Deferred($loop);

// Producer: can resolve/reject
$deferred->resolve($value);

// Consumer: can only then/catch/finally/wait
$promise = $deferred->promise;
```

## 7. Blocking Wait

`Promise::wait()` supports two modes:

### With EventLoop
Uses `Suspension` API: registers then() handlers that call
`$suspension->resume()` / `$suspension->throw()`, then calls
`$suspension->suspend()` which runs the loop until settlement.

### Without EventLoop (test/CLI)
Spin-waits with `usleep(1000)` and a 30-second deadline. Throws
`PromiseException` (code 3015) on timeout.

## 8. Static Factories

```php
Promise::resolved($value, ?$loop)  // Pre-fulfilled promise
Promise::rejected($reason, ?$loop) // Pre-rejected promise
```
