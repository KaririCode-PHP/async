<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Channel;

use KaririCode\Async\Contract\Channel;
use KaririCode\Async\Core\Channel\BroadcastChannel;
use KaririCode\Async\Core\Channel\BufferedChannel;
use KaririCode\Async\Core\Channel\ChannelIterator;
use KaririCode\Async\Core\Channel\UnbufferedChannel;
use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\ChannelFullException;
use KaririCode\Async\Exception\ChannelMisuseException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\Async\Exception\OutsideFiberException;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The waiting paths of both channels, on a real loop with fibers: what a
 * sender learns when its value is taken or the channel closes, what a
 * receiver gets, and the values neither may send.
 */
#[CoversClass(BufferedChannel::class)]
#[CoversClass(UnbufferedChannel::class)]
#[CoversClass(BroadcastChannel::class)]
#[CoversClass(ChannelIterator::class)]
#[CoversClass(ChannelClosedException::class)]
#[CoversClass(ChannelFullException::class)]
#[CoversClass(NullSentException::class)]
#[CoversClass(OutsideFiberException::class)]
final class ChannelHandoffTest extends TestCase
{
    /** @return iterable<string, array{\Closure(LoopDriver): Channel<mixed>}> */
    public static function channels(): iterable
    {
        // A buffer of 1 that a value already fills, so the next send waits as an unbuffered send does
        yield 'buffered, full' => [static function (LoopDriver $loop): Channel {
            $channel = new BufferedChannel($loop, 1);
            $channel->trySend('filler');

            return $channel;
        }];
        yield 'unbuffered' => [static fn(LoopDriver $loop): Channel => new UnbufferedChannel($loop)];
    }

    /** @param \Closure(LoopDriver): Channel<mixed> $make */
    #[DataProvider('channels')]
    #[Test]
    public function aValueTakenBeforeCloseCountsAsDelivered(\Closure $make): void
    {
        $loop = new LoopDriver();
        $channel = $make($loop);
        $outcome = [];

        $this->fiber(static function () use ($channel, &$outcome): void {
            try {
                $channel->send('last');
                $outcome[] = 'delivered';
            } catch (ChannelMisuseException $e) {
                $outcome[] = $e->getCode();
            }
        });
        // The consumer takes everything there is and closes at once, before the sender resumes
        $taken = [];
        while ($channel->tryReceive($value)) {
            $taken[] = $value;
        }
        $channel->close();
        $loop->run();

        self::assertContains('last', $taken);
        self::assertSame(['delivered'], $outcome, 'the sender is not told "closed" for a value that was taken');
    }

    /** @param \Closure(LoopDriver): Channel<mixed> $make */
    #[DataProvider('channels')]
    #[Group('fail-closed')]
    #[Test]
    public function aSenderStillWaitingWhenTheChannelClosesIsTold(\Closure $make): void
    {
        $loop = new LoopDriver();
        $channel = $make($loop);
        $outcome = [];

        $this->fiber(static function () use ($channel, &$outcome): void {
            try {
                $channel->send('never taken');
                $outcome[] = 'delivered';
            } catch (ChannelMisuseException $e) {
                $outcome[] = $e->getCode();
            }
        });
        $channel->close();
        $loop->run();

        self::assertSame([3020], $outcome);
    }

    /** @param \Closure(LoopDriver): Channel<mixed> $make */
    #[DataProvider('channels')]
    #[Test]
    public function waitingReceiversGetTheValueOrNullAtClose(\Closure $make): void
    {
        $loop = new LoopDriver();
        $channel = $make($loop);
        $channel->tryReceive($filler); // empty again
        $got = [];

        foreach (['first', 'second'] as $name) {
            $this->fiber(static function () use ($channel, $name, &$got): void {
                $got[$name] = $channel->receive();
            });
        }
        $channel->send('value'); // a receiver waits: handed over without waiting
        $channel->close();
        $loop->run();

        self::assertSame(['first' => 'value', 'second' => null], $got);
    }

    /** @param \Closure(LoopDriver): Channel<mixed> $make */
    #[DataProvider('channels')]
    #[Group('fail-closed')]
    #[Test]
    public function nullCannotBeSent(\Closure $make): void
    {
        $channel = $make(new LoopDriver());

        foreach (['send', 'trySend'] as $method) {
            try {
                $channel->{$method}(null);
                self::fail($method);
            } catch (ChannelMisuseException $e) {
                self::assertSame(3022, $e->getCode());
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aFullBufferOutsideAFiberIsReportedNotWaitedFor(): void
    {
        $channel = new BufferedChannel(new LoopDriver(), 1);
        $channel->send('fits');

        $this->expectException(ChannelMisuseException::class);
        $this->expectExceptionCode(3021);
        $channel->send('does not');
    }

    #[Test]
    public function receivingOutsideAFiberIsReportedWhenItWouldWait(): void
    {
        foreach ([new BufferedChannel(new LoopDriver(), 1), new UnbufferedChannel(new LoopDriver())] as $channel) {
            try {
                $channel->receive();
                self::fail($channel::class);
            } catch (ChannelMisuseException $e) {
                self::assertSame(3023, $e->getCode());
            }

            $channel->close();
            self::assertNull($channel->receive(), 'a closed channel answers null without waiting');
        }
    }

    #[Test]
    public function aSenderWaitsForRoomAndTheBufferKeepsOrder(): void
    {
        $loop = new LoopDriver();
        $channel = new BufferedChannel($loop, 2);
        $received = [];

        $this->fiber(static function () use ($channel): void {
            foreach ([1, 2, 3, 4] as $value) {
                $channel->send($value); // 3 and 4 wait for room
            }

            $channel->close();
        });
        $this->fiber(static function () use ($channel, &$received): void {
            foreach (new ChannelIterator($channel) as $value) {
                $received[] = $value;
            }
        });
        $loop->run();

        self::assertSame([1, 2, 3, 4], $received);
        self::assertTrue($channel->isEmpty());
    }

    #[Test]
    public function valuesBufferedBeforeCloseCanStillBeReceived(): void
    {
        $channel = new BufferedChannel(new LoopDriver(), 3);
        $channel->send('a');
        $channel->send('b');
        $channel->close();

        self::assertFalse($channel->trySend('c'));
        self::assertSame(['a', 'b', null], [$channel->receive(), $channel->receive(), $channel->receive()]);
    }

    #[Test]
    public function tryOperationsOfAnUnbufferedChannelNeedAPartner(): void
    {
        $loop = new LoopDriver();
        $channel = new UnbufferedChannel($loop);

        self::assertFalse($channel->trySend('nobody receives'));
        self::assertFalse($channel->tryReceive($value));
        self::assertTrue($channel->isEmpty());
        self::assertCount(0, $channel);

        $this->fiber(static fn() => $channel->send('ready'));
        self::assertFalse($channel->isEmpty(), 'a sender waits');
        self::assertTrue($channel->tryReceive($value));
        self::assertSame('ready', $value);
        $loop->run();
    }

    #[Group('fail-closed')]
    #[Test]
    public function aBroadcastRefusesNullBeforeAnySubscriberGetsIt(): void
    {
        $broadcast = new BroadcastChannel(new LoopDriver());
        $subscriber = $broadcast->subscribe();

        try {
            $broadcast->send(null);
            self::fail('refused');
        } catch (ChannelMisuseException $e) {
            self::assertSame(3022, $e->getCode());
        }

        self::assertTrue($subscriber->isEmpty());
    }

    #[Test]
    public function aBroadcastDropsForAFullSubscriberAndSkipsAClosedOne(): void
    {
        $broadcast = new BroadcastChannel(new LoopDriver(), subscriberBufferCapacity: 1);
        $slow = $broadcast->subscribe();
        $gone = $broadcast->subscribe();
        $gone->close();

        self::assertSame(1, $broadcast->send('first'));
        self::assertSame(0, $broadcast->send('second'), 'lossy: the full subscriber misses it');
        self::assertSame(1, $broadcast->subscriberCount, 'the closed subscriber was dropped');
        self::assertSame('first', $slow->receive());
    }

    /** @param \Closure(): mixed $body */
    private function fiber(\Closure $body): void
    {
        (new \Fiber($body))->start();
    }

    #[Group('fail-closed')]
    #[Test]
    public function sendingOnAClosedChannelIsReported(): void
    {
        foreach ([new BufferedChannel(new LoopDriver(), 1), new UnbufferedChannel(new LoopDriver())] as $channel) {
            self::assertFalse($channel->isClosed());
            $channel->close();
            $channel->close(); // repeated: nothing more happens
            self::assertTrue($channel->isClosed());

            try {
                $channel->send('late');
                self::fail($channel::class);
            } catch (ChannelMisuseException $e) {
                self::assertSame(3020, $e->getCode());
            }
        }
    }

    #[Test]
    public function theIteratorKeysValuesFromZero(): void
    {
        $channel = new BufferedChannel(new LoopDriver(), 3);
        foreach (['a', 'b', 'c'] as $value) {
            $channel->send($value);
        }
        $channel->close();

        self::assertSame([0 => 'a', 1 => 'b', 2 => 'c'], iterator_to_array(new ChannelIterator($channel)));
    }
}
