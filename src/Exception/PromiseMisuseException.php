<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A promise was used against its rules: settled twice, read before settling,
 * resolved with itself, awaited without a loop, aggregated from nothing.
 *
 * Family: Configuration (Spec V4.3.3 §8.4). Built by PromiseException::alreadySettled(), PromiseException::notSettled(), PromiseException::resolutionCycle(), PromiseException::waitWithoutLoop(), PromiseException::emptyAggregate().
 *
 * @since 4.2.0
 */
final class PromiseMisuseException extends PromiseException implements Configuration {}
