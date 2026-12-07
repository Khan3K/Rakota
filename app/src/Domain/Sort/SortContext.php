<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class SortContext
{
    /**
     * @param TimetableVersion[] $versions
     * @param Override[] $overrides
     * @param array<int,array{name:string,code:?string}> $subjects
     */
    public function __construct(
        public readonly string $localDate,
        public readonly int $minute,
        public readonly string $timeTrust,
        public readonly string $sourceKind,
        public readonly ?string $semesterStart,
        public readonly ?string $semesterEnd,
        public readonly array $versions,
        public readonly array $overrides,
        public readonly int $graceMin,
        public readonly array $subjects
    ) {
    }
}
