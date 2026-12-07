<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class Override
{
    public function __construct(
        public readonly string $onDate,
        public readonly string $kind,
        public readonly int $subjectId,
        public readonly ?int $startMin = null,
        public readonly ?int $endMin = null
    ) {
    }
}
