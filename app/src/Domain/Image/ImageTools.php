<?php
declare(strict_types=1);

namespace Ilmu\Domain\Image;

use RuntimeException;

final class ImageTools
{
    /** @return array{0:int,1:int,2:string} width, height, mime */
    public static function info(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ilmu');
        if ($tmp === false) {
            throw new RuntimeException('Cannot create temporary file');
        }
        file_put_contents($tmp, $bytes);
        $info = @getimagesize($tmp);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        @unlink($tmp);
        if ($info === false) {
            $img = self::imagick($bytes);
            if ($img === null) {
                throw new RuntimeException('Not an image');
            }
            $w = $img->getImageWidth();
            $h = $img->getImageHeight();
            $mime = 'image/' . strtolower($img->getImageFormat());
            $img->clear();
            if ($w > 12000 || $h > 12000 || ($w * $h) > 60000000) {
                throw new RuntimeException('Image too large');
            }
            return [$w, $h, $mime];
        }
        $w = (int) $info[0];
        $h = (int) $info[1];
        if ($w > 12000 || $h > 12000 || ($w * $h) > 60000000) {
            throw new RuntimeException('Image too large');
        }
        return [$w, $h, $mime];
    }

    /** @return array{bytes:string,w:int,h:int} */
    public static function toJpeg(string $bytes, int $maxLong = 1600, int $quality = 82): array
    {
        @ini_set('memory_limit', '512M');
        $info = @getimagesizefromstring($bytes);
        $pixels = is_array($info) ? ((int) $info[0] * (int) $info[1]) : 0;
        $preferImagick = class_exists(\Imagick::class) && ($info === false || max((int) ($info[0] ?? 0), (int) ($info[1] ?? 0)) > 2500 || $pixels > 8000000);
        if ($preferImagick) {
            $im = self::imagick($bytes);
            if ($im !== null) {
                $im->autoOrient();
                $w = $im->getImageWidth();
                $h = $im->getImageHeight();
                $scale = min(1.0, $maxLong / max($w, $h));
                $im->thumbnailImage(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), true);
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality($quality);
                $out = $im->getImageBlob();
                $nw = $im->getImageWidth();
                $nh = $im->getImageHeight();
                $im->clear();
                return ['bytes' => $out, 'w' => $nw, 'h' => $nh];
            }
        }
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            $im = self::imagick($bytes);
            if ($im === null) {
                throw new RuntimeException('Cannot decode image');
            }
            $im->autoOrient();
            $w = $im->getImageWidth();
            $h = $im->getImageHeight();
            $scale = min(1.0, $maxLong / max($w, $h));
            $im->thumbnailImage(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), true);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality($quality);
            $out = $im->getImageBlob();
            $nw = $im->getImageWidth();
            $nh = $im->getImageHeight();
            $im->clear();
            return ['bytes' => $out, 'w' => $nw, 'h' => $nh];
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, $maxLong / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        ob_start();
        imagejpeg($canvas, null, $quality);
        $out = (string) ob_get_clean();
        imagedestroy($canvas);
        return ['bytes' => $out, 'w' => $nw, 'h' => $nh];
    }

    /** @return array{bytes:string,w:int,h:int} */
    public static function thumbnail(string $bytes, int $size = 320): array
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            $im = self::imagick($bytes);
            if ($im === null) {
                throw new RuntimeException('Cannot decode image');
            }
            $im->autoOrient();
            $w = $im->getImageWidth();
            $h = $im->getImageHeight();
            $scale = min(1.0, $size / max($w, $h));
            $im->thumbnailImage(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), true);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(78);
            $out = $im->getImageBlob();
            $nw = $im->getImageWidth();
            $nh = $im->getImageHeight();
            $im->clear();
            return ['bytes' => $out, 'w' => $nw, 'h' => $nh];
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, $size / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        ob_start();
        imagejpeg($canvas, null, 78);
        $out = (string) ob_get_clean();
        imagedestroy($canvas);
        return ['bytes' => $out, 'w' => $nw, 'h' => $nh];
    }

    public static function applyOrientation(string $bytes, int $orientation): string
    {
        if ($orientation < 2 || !function_exists('imagerotate')) {
            return $bytes;
        }
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return $bytes;
        }
        $img = match ($orientation) {
            3, 4 => imagerotate($img, 180, 0),
            5, 6 => imagerotate($img, -90, 0),
            7, 8 => imagerotate($img, 90, 0),
            default => $img,
        };
        if ($orientation === 2 || $orientation === 4 || $orientation === 5 || $orientation === 7) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }
        ob_start();
        imagejpeg($img, null, 92);
        $out = (string) ob_get_clean();
        imagedestroy($img);
        return $out;
    }

    /** Quick validation for edited uploads: decodable raster, sane dimensions. @return array{w:int,h:int} */
    public static function validateRaster(string $bytes): array
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw new RuntimeException('Not a decodable image');
        }
        $w = imagesx($img);
        $h = imagesy($img);
        imagedestroy($img);
        if ($w < 16 || $h < 16 || $w > 4000 || $h > 4000) {
            throw new RuntimeException('Edited image size out of range');
        }
        return ['w' => $w, 'h' => $h];
    }

    private static function imagick(string $bytes): ?\Imagick
    {
        if (!extension_loaded('imagick') || !class_exists('Imagick')) {
            return null;
        }
        try {
            $im = new \Imagick();
            $im->readImageBlob($bytes);
            return $im;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed> */
    public static function exif(string $path): array
    {
        if (!function_exists('exif_read_data')) {
            return [];
        }
        $data = @exif_read_data($path, 'EXIF,IFD0', true);
        return is_array($data) ? $data : [];
    }

    public static function exifValue(array $exif, string $section, string $key): ?string
    {
        $v = $exif[$section][$key] ?? $exif[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }
}
