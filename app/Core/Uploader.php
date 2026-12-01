<?php
declare(strict_types=1);

namespace App\Core;

class Uploader
{
    public const IMAGES = ['jpg', 'jpeg', 'png', 'webp'];
    public const PROOFS = ['jpg', 'jpeg', 'png', 'pdf'];
    /**
     * Whatever the customer hands over for reference — a phone photo, a CorelDRAW file, an
     * old bill as a Word document, a folder zipped up. Kept wide on purpose.
     *
     * Two things stay out, deliberately:
     *   - SVG, which can carry script and would run if a browser ever opened it inline
     *   - anything executable (php/phtml/phar are blocked again in store(), belt and braces)
     */
    public const ARTWORK = [
        // pictures
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'avif',
        // design / print
        'pdf', 'cdr', 'ai', 'psd', 'eps', 'indd', 'xcf', 'dwg', 'dxf', 'cpt',
        // documents
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'rtf', 'txt', 'csv',
        // fonts (a job often comes with the font it must be set in)
        'ttf', 'otf',
        // bundles
        'zip', 'rar', '7z', 'tar', 'gz',
    ];
    public const AUDIO = ['webm', 'ogg', 'mp3', 'm4a', 'wav'];

    private const MIME_MAP = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'webp' => ['image/webp'], 'pdf' => ['application/pdf'],
        'cdr' => ['application/octet-stream', 'application/x-cdr', 'application/coreldraw', 'image/x-coreldraw'],
        'ai' => ['application/postscript', 'application/pdf', 'application/illustrator'],
        'psd' => ['image/vnd.adobe.photoshop', 'application/octet-stream'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'eps' => ['application/postscript', 'image/x-eps', 'application/octet-stream'],
        'rar' => ['application/vnd.rar', 'application/x-rar-compressed', 'application/octet-stream'],
        'gif' => ['image/gif'], 'bmp' => ['image/bmp', 'image/x-ms-bmp'],
        'tif' => ['image/tiff'], 'tiff' => ['image/tiff'],
        // Types below are left unmapped on purpose — finfo reports them inconsistently
        // (docx as zip, heic as octet-stream, fonts as sfnt or octet-stream), so an
        // extension check plus the execute-nothing rule in uploads/ is the honest guard.
        'webm' => ['video/webm', 'audio/webm'], 'ogg' => ['audio/ogg', 'application/ogg', 'video/ogg'],
        'mp3' => ['audio/mpeg'], 'm4a' => ['audio/mp4', 'audio/x-m4a', 'video/mp4'], 'wav' => ['audio/wav', 'audio/x-wav'],
        'ico' => ['image/vnd.microsoft.icon', 'image/x-icon'],
    ];

    /**
     * Validate + store an uploaded file under uploads/{subdir}.
     * @return array{ok:bool,error?:string,path?:string,original?:string,mime?:string,size?:int}
     */
    public static function store(array $file, string $subdir, array $allowedExts, ?int $maxMb = null): array
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['ok' => false, 'error' => 'Invalid upload.'];
        }
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'No file uploaded.'];
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Upload failed (code ' . $file['error'] . ').'];
        }

        $maxMb = $maxMb ?? Settings::getInt('upload_max_mb', 15);
        if ((int)$file['size'] > $maxMb * 1024 * 1024) {
            return ['ok' => false, 'error' => "File exceeds the {$maxMb} MB limit."];
        }

        $original = (string)($file['name'] ?? 'file');
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'error' => 'File type .' . $ext . ' is not allowed.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowedMimes = self::MIME_MAP[$ext] ?? [];
        if ($allowedMimes && !in_array($mime, $allowedMimes, true)) {
            return ['ok' => false, 'error' => 'File content does not match its extension.'];
        }
        // Never allow anything PHP-ish regardless of claimed type
        if (preg_match('/php|phtml|phar/i', $ext) || str_contains($mime, 'php')) {
            return ['ok' => false, 'error' => 'File type not allowed.'];
        }

        $subdir = trim(preg_replace('/[^a-z0-9_\/\-]/i', '', $subdir) ?? '', '/');
        $dir = BASE_PATH . '/uploads/' . $subdir;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return ['ok' => false, 'error' => 'Upload directory is not writable.'];
        }

        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $dest)
            : @rename($file['tmp_name'], $dest);
        if (!$moved) {
            return ['ok' => false, 'error' => 'Could not save the file.'];
        }
        @chmod($dest, 0644);

        return [
            'ok' => true,
            'path' => $subdir . '/' . $name,
            'original' => substr($original, 0, 255),
            'mime' => $mime,
            'size' => (int)$file['size'],
        ];
    }

    /**
     * Shrink a catalogue picture and re-save it as WebP.
     *
     * A photo straight off a phone is four thousand pixels wide and three megabytes. Shown
     * in a 400px tile, every one of those bytes is wasted — and on a 4G connection in a
     * shop, that is the difference between a page that opens and one that does not. So:
     * scale to something a screen can actually use, then write WebP, which is about a
     * third of the size of the same JPEG at the same quality.
     *
     * WebP and not AVIF, deliberately. AVIF is smaller again, but the stored file is the
     * only one served — there is no <picture> fallback — so the format has to work on
     * every phone that reaches this shop, including the old ones. WebP does; AVIF misses
     * the oldest few per cent, and this PHP was not built with it in any case.
     *
     * The original is deleted once the smaller file is written: the shop has the real
     * artwork, this is only the picture on the website.
     *
     * Returns the new relative path, or the one it was given if nothing could be improved.
     */
    public static function optimize(string $relativePath, int $maxSide = 1600, int $quality = 82): string
    {
        $src = BASE_PATH . '/uploads/' . $relativePath;
        if (!is_file($src) || !function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
            return $relativePath;
        }
        $info = @getimagesize($src);
        if (!$info) {
            return $relativePath;
        }
        [$w, $h] = $info;
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            IMAGETYPE_WEBP => @imagecreatefromwebp($src),
            default => null,
        };
        if (!$img) {
            return $relativePath;
        }

        $scale = min(1.0, $maxSide / max($w, $h));
        if ($scale < 1.0) {
            $nw = max(1, (int)round($w * $scale));
            $nh = max(1, (int)round($h * $scale));
            $small = imagecreatetruecolor($nw, $nh);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $small;
        } else {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }

        $base = preg_replace('/\.[a-z0-9]+$/i', '', $relativePath);
        $best = $relativePath;
        $bestSize = (int)filesize($src);

        // Try WebP, and keep it only if it really is smaller. A flat PNG — a logo, a solid
        // background — often comes out bigger as lossy WebP, and swapping it would make
        // the page slower, not faster.
        $rel = $base . '.webp';
        if ($rel !== $relativePath) {
            $out = BASE_PATH . '/uploads/' . $rel;
            if (@imagewebp($img, $out, $quality)) {
                $size = (int)@filesize($out);
                if ($size > 0 && $size < $bestSize) {
                    $best = $rel;
                    $bestSize = $size;
                } else {
                    @unlink($out);
                }
            }
        }

        // WebP refused, but the picture was still four times wider than any screen needs.
        // Re-save it in its own format at the smaller size rather than leave it huge.
        if ($best === $relativePath && $scale < 1.0) {
            $tmp = $src . '.tmp';
            $saved = match ($info[2]) {
                IMAGETYPE_JPEG => @imagejpeg($img, $tmp, $quality),
                IMAGETYPE_PNG => @imagepng($img, $tmp, 9),
                IMAGETYPE_WEBP => @imagewebp($img, $tmp, $quality),
                default => false,
            };
            if ($saved && (int)@filesize($tmp) > 0 && (int)filesize($tmp) < $bestSize) {
                @rename($tmp, $src);
                clearstatcache(true, $src);
            } else {
                @unlink($tmp);
            }
        }
        imagedestroy($img);

        if ($best !== $relativePath) {
            @unlink($src);
        }
        @chmod(BASE_PATH . '/uploads/' . $best, 0644);
        return $best;
    }

    /** Create a thumbnail (max 400px) for an image; returns relative path or null. */
    public static function thumbnail(string $relativePath, int $maxSide = 400): ?string
    {
        $src = BASE_PATH . '/uploads/' . $relativePath;
        if (!is_file($src) || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $info = @getimagesize($src);
        if (!$info) {
            return null;
        }
        [$w, $h] = $info;
        $scale = min(1, $maxSide / max($w, $h));
        $tw = max(1, (int)($w * $scale));
        $th = max(1, (int)($h * $scale));
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            IMAGETYPE_WEBP => @imagecreatefromwebp($src),
            default => null,
        };
        if (!$img) {
            return null;
        }
        $thumb = imagecreatetruecolor($tw, $th);
        imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
        imagecopyresampled($thumb, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        $rel = preg_replace('/(\.[a-z0-9]+)$/i', '_thumb.jpg', $relativePath);
        imagejpeg($thumb, BASE_PATH . '/uploads/' . $rel, 82);
        imagedestroy($img);
        imagedestroy($thumb);
        return $rel;
    }

    /** Diagonal business-name watermark on an image proof; returns relative path or null. */
    public static function watermark(string $relativePath, string $text): ?string
    {
        $src = BASE_PATH . '/uploads/' . $relativePath;
        if (!is_file($src) || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $info = @getimagesize($src);
        if (!$info) {
            return null; // PDFs etc. — serve as-is with overlay handled client-side
        }
        [$w, $h] = $info;
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            IMAGETYPE_WEBP => @imagecreatefromwebp($src),
            default => null,
        };
        if (!$img) {
            return null;
        }
        $color = imagecolorallocatealpha($img, 120, 120, 120, 85);
        $text = $text !== '' ? $text : 'PROOF';
        $step = max(160, (int)($w / 4));
        $fontSize = 5;
        $textW = imagefontwidth($fontSize) * strlen($text);
        for ($y = -$h; $y < $h * 2; $y += $step) {
            for ($x = -$w; $x < $w * 2; $x += ($textW + $step)) {
                imagestring($img, $fontSize, $x, $y, $text . '  •  PROOF', $color);
            }
        }
        $rel = preg_replace('/(\.[a-z0-9]+)$/i', '_wm.jpg', $relativePath);
        imagejpeg($img, BASE_PATH . '/uploads/' . $rel, 85);
        imagedestroy($img);
        return $rel;
    }
}
