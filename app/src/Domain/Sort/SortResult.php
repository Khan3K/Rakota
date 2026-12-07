<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class SortResult
{
    /** @param string[] $reasons */
    public function __construct(
        public readonly string $bucket,
        public readonly ?int $subjectId,
        public readonly string $method,
        public readonly ?float $confidence,
        public readonly bool $nearEdge,
        public readonly array $reasons,
        public readonly string $timeTrust
    ) {
    }

    public function isPlaced(): bool
    {
        return $this->bucket !== 'review';
    }
}
