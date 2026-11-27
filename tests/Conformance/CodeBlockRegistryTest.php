<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Conformance;

use KaririCode\Async\Exception\AsCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AsCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-005).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function asCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(AsCode::class);

        self::assertSame('AS', $table->prefix);
        self::assertSame([3000, 3049], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/async |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/async');
        self::assertMatchesRegularExpression('/\A\| 3000–3049 \| AS \| kariricode\/async \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'configuration and integrations' => [3000, 3009],
            'promises' => [3010, 3019],
            'channels' => [3020, 3029],
            'workers' => [3030, 3039],
            'scheduling' => [3040, 3049],
        ];

        foreach (AsCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
