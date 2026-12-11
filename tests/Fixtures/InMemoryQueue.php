<?php

declare(strict_types=1);

namespace AUS\SentryAsync\Tests\Fixtures;

use AUS\SentryAsync\Entry\EntryInterface;
use AUS\SentryAsync\Queue\QueueInterface;

use function array_key_last;
use function count;

final class InMemoryQueue implements QueueInterface
{
    private int $lastKey = -1;

    /**
     * @param array<int, EntryInterface> $entries
     */
    public function __construct(private array $entries)
    {
    }

    /**
     * Like FileQueue: returns every entry once per iteration, only remove() deletes it.
     */
    public function pop(string &$identifier): ?EntryInterface
    {
        foreach ($this->entries as $key => $entry) {
            if ($key > $this->lastKey) {
                $this->lastKey = $key;
                $identifier = (string)$key;
                return $entry;
            }
        }

        $this->lastKey = -1;
        return null;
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
