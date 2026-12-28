<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Fixture;

use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\CallPermit;
use KaririCode\Contract\Resilience\ManualCircuitBreaker;

/** A ManualCircuitBreaker that admits unless opened and records every settlement, or throws $failure instead. */
final class RecordingCircuitBreaker implements ManualCircuitBreaker
{
    public bool $open = false;

    /** @var list<string> */
    public array $events = [];

    public ?\Throwable $failure = null;

    public function __construct(
        private readonly ?int $retryAfterSeconds = null,
    ) {}

    #[\Override]
    public function execute(callable $operation): mixed
    {
        $permit = $this->acquirePermit();

        try {
            $result = $operation();
        } catch (\Throwable $error) {
            $this->recordFailure($permit, $error);

            throw $error;
        }

        $this->recordSuccess($permit);

        return $result;
    }

    #[\Override]
    public function isOpen(): bool
    {
        return $this->open;
    }

    #[\Override]
    public function tryAcquirePermit(): ?CallPermit
    {
        if ($this->open) {
            return null;
        }

        $this->events[] = 'acquired';

        return new class implements CallPermit {};
    }

    #[\Override]
    public function acquirePermit(): CallPermit
    {
        return $this->tryAcquirePermit() ?? throw new class ($this->retryAfterSeconds) extends \RuntimeException implements CallNotPermittedException {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('Circuit open.');
            }
        };
    }

    #[\Override]
    public function recordSuccess(CallPermit $permit): void
    {
        $this->record('success');
    }

    #[\Override]
    public function recordFailure(CallPermit $permit, \Throwable $error): void
    {
        $this->record('failure: ' . $error->getMessage());
    }

    #[\Override]
    public function releasePermit(CallPermit $permit): void
    {
        $this->events[] = 'released';
    }

    private function record(string $event): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->events[] = $event;
    }
}
