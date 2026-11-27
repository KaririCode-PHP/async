<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Fixture;

use Psr\EventDispatcher\EventDispatcherInterface;

/** A PSR-14 dispatcher whose only listener records the event, or fails. */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $dispatched = [];

    public ?\Throwable $failure = null;

    #[\Override]
    public function dispatch(object $event): object
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->dispatched[] = $event;

        return $event;
    }
}
