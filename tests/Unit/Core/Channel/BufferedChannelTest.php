<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Channel;

use KaririCode\Async\Core\Channel\BufferedChannel;
use KaririCode\Async\Exception\ChannelMisuseException;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BufferedChannel::class)]
#[CoversClass(ChannelMisuseException::class)]
#[CoversClass(InvalidConfigurationException::class)]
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

    public function testInvalidCapacityThrows(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(3024);
        new BufferedChannel($this->loop, 0);
    }

    public function testTrySendAndTryReceive(): void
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

    public function testClosePreventsFurtherSends(): void
    {
        $channel = new BufferedChannel($this->loop, 2);
        $channel->close();

        $this->assertTrue($channel->isClosed());
        $this->assertFalse($channel->trySend('nope'));
    }

    public function testSendOnClosedChannelThrows(): void
    {
        $channel = new BufferedChannel($this->loop, 2);
        $channel->close();

        $this->expectException(ChannelMisuseException::class);
        $channel->send('nope');
    }

    public function testReceiveReturnsNullWhenClosedAndEmpty(): void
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

    public function testIsEmptyReflectsBufferState(): void
    {
        $channel = new BufferedChannel($this->loop, 5);

        $this->assertTrue($channel->isEmpty());

        $channel->trySend(1);
        $this->assertFalse($channel->isEmpty());

        $value = null;
        $channel->tryReceive($value);
        $this->assertTrue($channel->isEmpty());
    }

    public function testGetCapacity(): void
    {
        $channel = new BufferedChannel($this->loop, 10);
        $this->assertSame(10, $channel->capacity);
    }
}
