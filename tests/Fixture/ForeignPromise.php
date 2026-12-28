<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Fixture;

use KaririCode\EventLoop\Contract\EventLoop;

/** A promise of another library: this package only knows that it has then(). It settles $seconds after then(). */
final readonly class ForeignPromise
{
    public function __construct(
        private EventLoop $loop,
        private mixed $outcome,
        private float $seconds = 0.001,
    ) {}

    public function then(callable $onFulfilled, callable $onRejected): self
    {
        $this->loop->delay($this->seconds, function () use ($onFulfilled, $onRejected): void {
            $this->outcome instanceof \Throwable ? $onRejected($this->outcome) : $onFulfilled($this->outcome);
        });

        return $this;
    }
}
