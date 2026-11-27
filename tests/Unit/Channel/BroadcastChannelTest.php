<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Channel;

use KaririCode\Async\Channel\BroadcastChannel;
use KaririCode\Async\Exception\ChannelException;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\TestCase;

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

    public function testSubscribeCreatesChannel(): void
    {
        $broadcast = new BroadcastChannel($this->loop);

        $sub = $broadcast->subscribe();
        $this->assertSame(1, $broadcast->subscriberCount);

        $broadcast->subscribe();
        $this->assertSame(2, $broadcast->subscriberCount);
    }

    public function testSendDeliversToAllSubscribers(): void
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

    public function testUnsubscribeRemovesChannel(): void
    {
        $broadcast = new BroadcastChannel($this->loop);

        $sub = $broadcast->subscribe();
        $this->assertSame(1, $broadcast->subscriberCount);

        $broadcast->unsubscribe($sub);
        $this->assertSame(0, $broadcast->subscriberCount);
    }

    public function testCloseClosesAllSubscribers(): void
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

    public function testSendOnClosedBroadcastThrows(): void
    {
        $broadcast = new BroadcastChannel($this->loop);
        $broadcast->close();

        $this->expectException(ChannelException::class);
        $broadcast->send('nope');
    }

    public function testSubscribeOnClosedBroadcastThrows(): void
    {
        $broadcast = new BroadcastChannel($this->loop);
        $broadcast->close();

        $this->expectException(ChannelException::class);
        $broadcast->subscribe();
    }
}
