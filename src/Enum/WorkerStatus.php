<?php

declare(strict_types=1);

namespace KaririCode\Async\Enum;

/**
 * Worker lifecycle status.
 *
 * @since 4.0.0
 */
enum WorkerStatus: string
{
    case Idle = 'idle';
    case Running = 'running';
    case Stopped = 'stopped';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return $this === self::Idle || $this === self::Running;
    }
}
