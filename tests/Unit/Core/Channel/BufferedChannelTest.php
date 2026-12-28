<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Channel;

use KaririCode\Async\Core\Channel\BufferedChannel;
use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\ChannelFullException;
use KaririCode\Async\Exception\ChannelMisuseException;
use KaririCode\Async\Exception\InvalidCapacityException;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\Async\Exception\OutsideFiberException;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BufferedChannel::class)]
#[CoversClass(ChannelClosedException::class)]
#[CoversClass(ChannelFullException::class)]
#[CoversClass(NullSentException::class)]
#[CoversClass(OutsideFiberException::class)]
#[CoversClass(InvalidCapacityException::class)]
final class BufferedChannelTest extends TestCase
{
    private EventLoop $loop;

    protected function setUp(): void
    {
        $this->loop = $this->createMock(EventLoop::class);
        $this->loop->method('defer')->willReturnCallback(function (callable $cb): string {
            $cb();

            return 'cb-1';
        });
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidCapacityThrows(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(3024);
        new BufferedChannel($this->loop, 0);
    }

    #[Test]
    public function trySendAndTryReceive(): void
    {
        $channel = new BufferedChannel($this->loop, 3);

        $this->assertTrue($channel->trySend('a'));
        $this->assertTrue($channel->trySend('b'));
        $this->assertTrue($channel->trySend('c'));
        $this->assertFalse($channel->trySend('d')); // Buffer full

        $this->assertSame(3, $channel->count());

        $value = null;
        $this->assertTrue($channel->tryReceive($value));
        $this->assertSame('a', $value);

        $this->assertTrue($channel->tryReceive($value));
        $this->assertSame('b', $value);

        $this->assertTrue($channel->tryReceive($value));
        $this->assertSame('c', $value);

        $this->assertFalse($channel->tryReceive($value));
    }

    #[Group('fail-closed')]
    #[Test]
    public function closePreventsFurtherSends(): void
    {
        $channel = new BufferedChannel($this->loop, 2);
        $channel->close();

        $this->assertTrue($channel->isClosed());
        $this->assertFalse($channel->trySend('nope'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function sendOnClosedChannelThrows(): void
    {
        $channel = new BufferedChannel($this->loop, 2);
        $channel->close();

        $this->expectException(ChannelMisuseException::class);
        $channel->send('nope');
    }

    #[Test]
    public function receiveReturnsNullWhenClosedAndEmpty(): void
    {
        $channel = new BufferedChannel($this->loop, 2);
        $channel->trySend('last');

        $value = null;
        $channel->tryReceive($value);
        $this->assertSame('last', $value);

        $channel->close();

        // receive() on closed+empty returns null (but requires Fiber for blocking path)
        // Test via tryReceive
        $this->assertFalse($channel->tryReceive($value));
    }

    #[Test]
    public function isEmptyReflectsBufferState(): void
    {
        $channel = new BufferedChannel($this->loop, 5);

        $this->assertTrue($channel->isEmpty());

        $channel->trySend(1);
        $this->assertFalse($channel->isEmpty());

        $value = null;
        $channel->tryReceive($value);
        $this->assertTrue($channel->isEmpty());
    }

    #[Test]
    public function getCapacity(): void
    {
        $channel = new BufferedChannel($this->loop, 10);
        $this->assertSame(10, $channel->capacity);
    }
}
