<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class TimestampTrust
{
    /**
     * @param array{source_kind:string,exif_local:?string,name_local:?string,offset_min:int,last_modified:?int} $meta
     * @return array{trust:string,local:?string,offset_min:int}
     */
    public static function resolve(array $meta): array
    {
        $source = $meta['source_kind'];
        $offset = max(-840, min(840, (int) $meta['offset_min']));

        if ($source === 'camera' && $meta['exif_local'] !== null) {
            return ['trust' => 'high', 'local' => $meta['exif_local'], 'offset_min' => $offset];
        }
        if ($source === 'edited' && $meta['exif_local'] !== null) {
            return ['trust' => 'medium', 'local' => $meta['exif_local'], 'offset_min' => $offset];
        }
        if ($source === 'screenshot' && $meta['name_local'] !== null) {
            return ['trust' => 'medium', 'local' => $meta['name_local'], 'offset_min' => $offset];
        }
        if ($source === 'messaging') {
            return ['trust' => 'low', 'local' => null, 'offset_min' => $offset];
        }
        if ($source === 'document') {
            // documents carry no embedded time; use the name/file date if provided
            if ($meta['name_local'] !== null) {
                return ['trust' => 'medium', 'local' => $meta['name_local'], 'offset_min' => $offset];
            }
            return ['trust' => 'low', 'local' => null, 'offset_min' => $offset];
        }
        if ($meta['last_modified'] !== null) {
            return ['trust' => 'low', 'local' => null, 'offset_min' => $offset];
        }
        return ['trust' => 'none', 'local' => null, 'offset_min' => $offset];
    }
}
