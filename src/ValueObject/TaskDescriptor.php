<?php

declare(strict_types=1);

namespace KaririCode\Async\ValueObject;

use KaririCode\Async\Enum\TaskPriority;

/**
 * Immutable descriptor for a scheduled task.
 *
 * Returned by Scheduler::delay() and Scheduler::every() as an opaque
 * handle for cancellation.
 *
 * Example:
 *
 *     $descriptor = $scheduler->every(static fn () => ping(), 30.0);
 *     if ($descriptor->isRecurring()) {
 *         printf("%s repeats every %.0f s\n", $descriptor->id, $descriptor->intervalSeconds);
 *     }
 *     $scheduler->cancel($descriptor);
 *
 * @since 4.0.0
 */
final readonly class TaskDescriptor
{
    public function __construct(
        public string $id,
        public TaskPriority $priority,
        public float $scheduledAt,
        public ?float $intervalSeconds = null,
    ) {}

    public function isRecurring(): bool
    {
        return $this->intervalSeconds !== null;
    }
}
