<?php

declare(strict_types=1);

namespace AUS\SentryAsync\Tests\Fixtures;

use AUS\SentryAsync\Entry\EntryInterface;
use AUS\SentryAsync\Queue\QueueInterface;

use function array_key_first;
use function array_key_last;
use function count;

final class InMemoryQueue implements QueueInterface
{
    /**
     * @param array<int, EntryInterface> $entries
     */
    public function __construct(private array $entries)
    {
    }

    public function pop(string &$identifier): ?EntryInterface
    {
        $key = array_key_first($this->entries);
        if (null === $key) {
            return null;
        }

        $identifier = (string)$key;
        return $this->entries[$key];
    }

    public function push(EntryInterface $entry): string
    {
        $this->entries[] = $entry;
        return (string)array_key_last($this->entries);
    }

    public function remove(string $identifier): bool
    {
        if (!isset($this->entries[(int)$identifier])) {
            return false;
        }

        unset($this->entries[(int)$identifier]);
        return true;
    }

    public function count(): int
    {
        return count($this->entries);
    }
}
