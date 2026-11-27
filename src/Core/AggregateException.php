<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Exception\AsyncException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Carries multiple rejection reasons when all promises in any() reject.
 *
 * Analogous to JavaScript's AggregateError.
 *
 * @since 4.0.0
 */
final class AggregateException extends AsyncException implements Runtime
{
    /** @var list<\Throwable> */
    public readonly array $reasons;

    /**
     * @param list<\Throwable> $reasons
     */
    public function __construct(string $message, array $reasons)
    {
        parent::__construct($message, 3014);
        $this->reasons = $reasons;
    }

    /**
     * @param list<\Throwable> $reasons one per rejected promise, in input order
     */
    public static function allRejected(array $reasons): self
    {
        return new self('All promises were rejected.', $reasons);
    }
}
