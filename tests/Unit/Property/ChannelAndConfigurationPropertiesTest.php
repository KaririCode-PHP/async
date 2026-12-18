<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Property;

use Eris\Generators;
use Eris\TestTrait;
use KaririCode\Async\Core\Channel\BufferedChannel;
use KaririCode\Async\Exception\InvalidCapacityException;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\ValueObject\AsyncConfiguration;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A buffered channel keeps first-in first-out order within its capacity; AsyncConfiguration holds only legal values.
 *
 * Property-based (Spec V4.3.3 §19.3): each property runs over generated
 * inputs; a failure is shrunk to the smallest counterexample, and ERIS_SEED
 * reproduces a run.
 */
#[CoversClass(BufferedChannel::class)]
#[CoversClass(AsyncConfiguration::class)]
#[CoversClass(InvalidSettingException::class)]
#[CoversClass(InvalidCapacityException::class)]
final class ChannelAndConfigurationPropertiesTest extends TestCase
{
    use TestTrait;

    #[Test]
    public function aBufferedChannelIsFirstInFirstOutUpToItsCapacity(): void
    {
        $this->forAll(Generators::choose(1, 32), Generators::seq(Generators::choose(0, 1_000)))
            ->then(function (int $capacity, array $values): void {
                $channel = new BufferedChannel(new LoopDriver(), $capacity);
                $accepted = \array_slice($values, 0, $capacity);
                foreach ($accepted as $value) {
                    self::assertTrue($channel->trySend($value));
                }
                if (\count($accepted) === $capacity) {
                    self::assertFalse($channel->trySend(1), 'a full channel refuses without suspending');
                }

                $received = [];
                while ($channel->tryReceive($value)) {
                    $received[] = $value;
                }

                self::assertSame($accepted, $received);
            });
    }

    #[Test]
    public function anAsyncConfigurationExistsOnlyWithLegalValues(): void
    {
        $this->forAll(Generators::choose(-2, 10), Generators::choose(-3, 64))
            ->then(function (int $workers, int $buffer): void {
                $legal = $workers >= 1 && $buffer >= 1;
                $build = static fn() => new AsyncConfiguration(maxWorkers: $workers, broadcastBufferCapacity: $buffer);

                self::assertSame($legal, self::constructs($build));
            });
    }

    private static function constructs(\Closure $build): bool
    {
        try {
            $build();

            return true;
        } catch (InvalidConfigurationException) {
            return false;
        }
    }
}
