<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Fixture;

use Psr\SimpleCache\CacheInterface;

/** An in-memory PSR-16 cache that records the calls it receives. */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<string> */
    public array $calls = [];

    public ?\Throwable $failure = null;

    #[\Override]
    public function get(string $key, mixed $default = null): mixed
    {
        $this->record('get ' . $key);

        return \array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    #[\Override]
    public function set(string $key, mixed $value, \DateInterval|int|null $ttl = null): bool
    {
        $this->record('set ' . $key . ' ttl=' . (\is_int($ttl) ? (string) $ttl : 'none'));
        $this->values[$key] = $value;

        return true;
    }

    #[\Override]
    public function delete(string $key): bool
    {
        $this->record('delete ' . $key);
        $existed = \array_key_exists($key, $this->values);
        unset($this->values[$key]);

        return $existed;
    }

    #[\Override]
    public function clear(): bool
    {
        $this->values = [];

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return iterable<string, mixed>
     */
    #[\Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $found = [];

        foreach ($keys as $key) {
            $found[$key] = $this->get($key, $default);
        }

        return $found;
    }

    /** @param iterable<string, mixed> $values */
    #[\Override]
    public function setMultiple(iterable $values, \DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    /** @param iterable<string> $keys */
    #[\Override]
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    #[\Override]
    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->values);
    }

    private function record(string $call): void
    {
        $this->calls[] = $call;

        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
