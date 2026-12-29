<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Covers for the SEO Desk tests: real pictures made with GD, each one different
 * (the desk refuses a picture it has seen before), and a throwaway web root so
 * a test never writes into public/uploads.
 */
final class SeoDeskCovers
{
    private static int $n = 0;

    /** A data URL of a real picture, `$w` x `$h`, never the same bytes twice. */
    public static function dataUrl(int $w = 1600, int $h = 800, string $type = 'png'): string
    {
        $n = ++self::$n;
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 250, 228, 236));
        imagefilledrectangle($img, 40, 40, 40 + ($n % 200), 120, (int) imagecolorallocate($img, $n % 256, 120, 160));
        ob_start();
        $type === 'jpeg' ? imagejpeg($img, null, 80) : ($type === 'webp' ? imagewebp($img, null, 80) : imagepng($img));
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return 'data:image/'.$type.';base64,'.base64_encode($bytes);
    }

    /** Point public_path() at a fresh temporary folder; returns it. */
    public static function useTempWebRoot(): string
    {
        $dir = sys_get_temp_dir().'/kbb-desk-web-'.getmypid().'-'.bin2hex(random_bytes(4));
        mkdir($dir, 0755, true);
        app()->usePublicPath($dir);

        return $dir;
    }

    public static function removeTree(string $dir): void
    {
        if (! is_dir($dir) || ! str_contains($dir, 'kbb-desk-web-')) {
            return;
        }

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }

        @rmdir($dir);
    }
}
