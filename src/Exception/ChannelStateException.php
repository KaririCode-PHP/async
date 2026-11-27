<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The channel cannot take or give a value right now: closed, full or empty.
 *
 * Family: Runtime (Spec V4.3.3 §8.4). Built by ChannelException::closed(), ChannelException::bufferFull(), ChannelException::empty().
 *
 * @since 4.2.0
 */
final class ChannelStateException extends ChannelException implements Runtime {}
