<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class Slot
{
    public function __construct(
        public readonly int $id,
        public readonly int $subjectId,
        public readonly string $subjectName,
        public readonly ?string $subjectCode,
        public readonly int $weekday,
        public readonly int $startMin,
        public readonly int $endMin,
        public readonly ?string $type = null,
        public readonly ?string $room = null,
        public readonly ?string $section = null
    ) {
    }
}
