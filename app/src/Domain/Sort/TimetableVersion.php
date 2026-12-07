<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class TimetableVersion
{
    /** @param Slot[] $slots */
    public function __construct(
        public readonly int $id,
        public readonly string $effectiveFrom,
        public readonly array $slots
    ) {
    }
}
