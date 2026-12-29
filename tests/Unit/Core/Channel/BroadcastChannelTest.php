<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Channel;

use KaririCode\Async\Core\Channel\BroadcastChannel;
use KaririCode\Async\Core\Channel\BufferedChannel;
use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\ChannelMisuseException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BroadcastChannel::class)]
#[CoversClass(BufferedChannel::class)]
#[CoversClass(ChannelClosedException::class)]
#[CoversClass(NullSentException::class)]
final class BroadcastChannelTest extends TestCase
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

    #[Test]
    public function subscribeCreatesChannel(): void
    {
        $broadcast = new BroadcastChannel($this->loop);

        $sub = $broadcast->subscribe();
        $this->assertSame(1, $broadcast->subscriberCount);

        $broadcast->subscribe();
        $this->assertSame(2, $broadcast->subscriberCount);
    }

    #[Test]
    public function sendDeliversToAllSubscribers(): void
    {
        $broadcast = new BroadcastChannel($this->loop);

        $sub1 = $broadcast->subscribe();
        $sub2 = $broadcast->subscribe();

        $delivered = $broadcast->send('hello');
        $this->assertSame(2, $delivered);

        $value1 = null;
        $sub1->tryReceive($value1);
        $this->assertSame('hello', $value1);

        $value2 = null;
        $sub2->tryReceive($value2);
        $this->assertSame('hello', $value2);
    }

    #[Test]
    public function unsubscribeRemovesChannel(): void
    {
        $broadcast = new BroadcastChannel($this->loop);

        $sub = $broadcast->subscribe();
        $this->assertSame(1, $broadcast->subscriberCount);

        $broadcast->unsubscribe($sub);
        $this->assertSame(0, $broadcast->subscriberCount);
    }

    #[Test]
    public function closeClosesAllSubscribers(): void
    {
        $broadcast = new BroadcastChannel($this->loop);

        $sub1 = $broadcast->subscribe();
        $sub2 = $broadcast->subscribe();

        $broadcast->close();

        $this->assertTrue($broadcast->isClosed());
        $this->assertTrue($sub1->isClosed());
        $this->assertTrue($sub2->isClosed());
        $this->assertSame(0, $broadcast->subscriberCount);
    }

    #[Group('fail-closed')]
    #[Test]
    public function sendOnClosedBroadcastThrows(): void
    {
        $broadcast = new BroadcastChannel($this->loop);
        $broadcast->close();

        $this->expectException(ChannelMisuseException::class);
        $broadcast->send('nope');
    }

    #[Group('fail-closed')]
    #[Test]
    public function subscribeOnClosedBroadcastThrows(): void
    {
        $broadcast = new BroadcastChannel($this->loop);
        $broadcast->close();

        $this->expectException(ChannelMisuseException::class);
        $broadcast->subscribe();
    }

    #[Test]
    public function eachSubscriberGetsABufferOf64ByDefault(): void
    {
        self::assertSame(64, (new BroadcastChannel($this->loop))->subscribe()->capacity);
        self::assertSame(3, (new BroadcastChannel($this->loop, subscriberBufferCapacity: 3))->subscribe()->capacity);
    }

    #[Test]
    public function unsubscribingClosesTheChannelAndLeavesOthersAlone(): void
    {
        $broadcast = new BroadcastChannel($this->loop);
        $leaving = $broadcast->subscribe();
        $staying = $broadcast->subscribe();
        $stranger = new BufferedChannel($this->loop, 1);

        $broadcast->unsubscribe($leaving);
        $broadcast->unsubscribe($stranger); // not a subscriber: nothing happens

        self::assertTrue($leaving->isClosed());
        self::assertFalse($staying->isClosed());
        self::assertFalse($stranger->isClosed());
        self::assertSame(1, $broadcast->subscriberCount);
        self::assertSame(1, $broadcast->send('after'), 'only the remaining subscriber takes it');
    }

    #[Group('fail-closed')]
    #[Test]
    public function nullIsRefusedEvenWithoutSubscribers(): void
    {
        $this->expectException(ChannelMisuseException::class);
        $this->expectExceptionCode(3022);

        (new BroadcastChannel($this->loop))->send(null);
    }

    #[Test]
    public function aClosedSubscriberDoesNotStopTheOnesAfterIt(): void
    {
        $broadcast = new BroadcastChannel($this->loop);
        $broadcast->subscribe()->close();
        $live = $broadcast->subscribe();

        self::assertSame(1, $broadcast->send('value'));
        self::assertTrue($live->tryReceive($value));
        self::assertSame('value', $value);
    }
}
