<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseFactory;
use KaririCode\Contract\Async\Promise as PromisePort;
use KaririCode\Contract\Async\PromiseFactory as PromiseFactoryPort;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The contract's promise port on this package's promises (ADR-010): what a
 * consumer that knows only kariricode/contract composes, Algorithm 2 of
 * ARFA 1.3 included.
 */
#[CoversClass(PromiseFactory::class)]
#[CoversClass(Promise::class)]
final class PromiseFactoryTest extends TestCase
{
    #[Test]
    public function thePromisesAreTheContractsPort(): void
    {
        $promises = new PromiseFactory(new LoopDriver());

        self::assertInstanceOf(PromiseFactoryPort::class, $promises);
        self::assertInstanceOf(PromisePort::class, $promises->resolved(1));
        self::assertInstanceOf(PromisePort::class, $promises->rejected(new \LogicException('x')));
    }

    #[Test]
    public function aChainStartsOnTheLoopAndAdoptsAPromiseAHandlerReturns(): void
    {
        $loop = new LoopDriver();
        $promises = new PromiseFactory($loop);
        $outcome = [];

        self::port($promises)->resolved(21)
            ->then(static fn(int $value): PromisePort => $promises->resolved($value * 2))
            ->then(static function (int $value) use (&$outcome): void {
                $outcome[] = $value;
            });

        self::assertSame([], $outcome, 'nothing runs before the loop');

        $loop->run();

        self::assertSame([42], $outcome);
    }

    #[Test]
    public function anErrorPropagatesUntilARejectionHandlerRecoversIt(): void
    {
        $loop = new LoopDriver();
        $promises = new PromiseFactory($loop);
        $stages = [
            static fn(array $order): array => [...$order, 'priced' => 42],
            static fn(array $order): never => throw new \RuntimeException('stock service down'),
            static fn(array $order): array => [...$order, 'shipped' => true],
        ];
        $chain = self::port($promises)->resolved(['sku' => 'A-1']);

        foreach ($stages as $stage) {
            $chain = $chain->then($stage);
        }

        $recovered = null;
        $chain->then(null, static fn(\Throwable $error): string => $error->getMessage())
            ->then(static function (string $message) use (&$recovered): void {
                $recovered = $message;
            });
        $loop->run();

        self::assertSame('stock service down', $recovered);
    }

    #[Test]
    public function rejectedNeverFulfils(): void
    {
        $loop = new LoopDriver();
        $fulfilled = false;
        $reason = null;

        (new PromiseFactory($loop))->rejected(new \LogicException('refused'))->then(
            static function () use (&$fulfilled): void {
                $fulfilled = true;
            },
            static function (\Throwable $error) use (&$reason): void {
                $reason = $error->getMessage();
            },
        );
        $loop->run();

        self::assertFalse($fulfilled);
        self::assertSame('refused', $reason);
    }

    private static function port(PromiseFactoryPort $promises): PromiseFactoryPort
    {
        return $promises;
    }
}
