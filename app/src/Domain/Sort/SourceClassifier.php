<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class SourceClassifier
{
    public static function classify(string $nameClass, bool $hasMakeModel, bool $hasEditingSoftware, string $mime): string
    {
        if ($hasEditingSoftware) {
            return 'edited';
        }
        if ($hasMakeModel) {
            return 'camera';
        }
        if ($nameClass === 'screenshot' || $mime === 'image/png') {
            return 'screenshot';
        }
        if ($nameClass === 'messaging') {
            return 'messaging';
        }
        // A plain JPEG is not necessarily a chat image. Without camera,
        // screenshot or messaging signals, leave the source unknown.
        return 'unknown';
    }
}
