<?php
declare(strict_types=1);

/** Checks uploads by their content, removes metadata and makes thumbnails. */
final class Media
{
    private const TYPES = [
        'image/jpeg' => '.jpg', 'image/png' => '.png', 'image/gif' => '.gif', 'image/webp' => '.webp',
        'video/webm' => '.webm', 'video/mp4' => '.mp4',
    ];
    private const MAX_SIDE = 10000;
    private const MAX_PIXELS = 16000000;

    public static function hasFfmpeg(): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        return self::exec(['ffmpeg', '-version']) !== null && self::exec(['ffprobe', '-version']) !== null;
    }

    public function inspect(string $path, string $name, array $board): array
    {
        $size = (int) filesize($path);
        if ($size > $board['max_file']) {
            throw new UserError(__('File is too large. The limit is {size}.', ['size' => self::size($board['max_file'])]));
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $ext = self::TYPES[$mime] ?? null;
        $video = $ext === '.webm' || $ext === '.mp4';
        if ($ext === null || ($video && !($board['video'] && self::hasFfmpeg()))) {
            throw new UserError(__('That file type is not supported.'));
        }
        if ($video) {
            [$w, $h] = $this->probe($path, $ext);
        } else {
            $info = @getimagesize($path);
            if ($info === false || image_type_to_mime_type($info[2]) !== $mime) {
                throw new UserError(__('That file type is not supported, or the file is damaged.'));
            }
            [$w, $h] = $info;
        }
        if ($w < 1 || $h < 1 || $w > self::MAX_SIDE || $h > self::MAX_SIDE || $w * $h > self::MAX_PIXELS) {
            throw new UserError(__('Image dimensions are too large.'));
        }
        $base = pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME);
        $base = mb_check_encoding($base, 'UTF-8') ? preg_replace('/[\x00-\x1F\x7F\/\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $base) : '';
        return ['ext' => $ext, 'w' => $w, 'h' => $h, 'hash' => hash_file('sha256', $path), 'filename' => mb_substr($base, 0, 150) ?: 'file'];
    }

    /** Writes the file and its thumbnail. @return array{fsize: int, tn_w: int, tn_h: int} */
    public function save(string $source, array $media, string $dir, string $tim, int $max): array
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create $dir");
        }
        $target = "$dir/$tim{$media['ext']}";
        $thumb = "$dir/{$tim}s.jpg";
        $scale = min(1, $max / max($media['w'], $media['h']));
        $tw = max(1, (int) round($media['w'] * $scale));
        $th = max(1, (int) round($media['h'] * $scale));
        $image = null;

        switch ($media['ext']) {
            case '.jpg':
                $image = $this->decode('imagecreatefromjpeg', $source);
                $exif = function_exists('exif_read_data') ? @exif_read_data($source) : false;
                $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
                $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
                if ($angle !== 0) {
                    $image = imagerotate($image, $angle, 0);
                    if (abs($angle) === 90) {
                        [$tw, $th] = [$th, $tw];
                    }
                }
                imagejpeg($image, $target, 92);
                break;
            case '.png':
                $image = $this->decode('imagecreatefrompng', $source);
                imagesavealpha($image, true);
                imagepng($image, $target);
                break;
            case '.gif':
                copy($source, $target);
                $image = $this->decode('imagecreatefromgif', $source);
                break;
            case '.webp':
                $data = self::stripWebp((string) file_get_contents($source));
                file_put_contents($target, $data);
                // GD cannot decode animated WebP, so those get a plain thumbnail.
                $image = str_contains($data, 'ANMF') ? null : $this->decode('imagecreatefromwebp', $source);
                break;
            default:
                $format = $media['ext'] === '.webm' ? 'matroska' : 'mov';
                $ok = self::exec(['ffmpeg', '-v', 'error', '-y', '-protocol_whitelist', 'file', '-f', $format, '-i', $source,
                    '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-c', 'copy', $target]);
                if ($ok === null) {
                    throw new UserError(__('That video could not be processed.'));
                }
                $frame = "$dir/{$tim}f.png";
                self::exec(['ffmpeg', '-v', 'error', '-y', '-i', $target, '-frames:v', '1', $frame]);
                if (is_file($frame)) {
                    $image = $this->decode('imagecreatefrompng', $frame);
                    unlink($frame);
                }
        }

        $canvas = imagecreatetruecolor($tw, $th);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 220, 220, 220));
        if ($image !== null) {
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $tw, $th, imagesx($image), imagesy($image));
        }
        imagejpeg($canvas, $thumb, 80);
        clearstatcache(true, $target);
        return ['fsize' => (int) filesize($target), 'tn_w' => $tw, 'tn_h' => $th];
    }

    private function decode(string $function, string $path): GdImage
    {
        $image = @$function($path);
        if ($image === false) {
            throw new UserError(__('That image is damaged and could not be read.'));
        }
        return $image;
    }

    /** Removes EXIF and XMP chunks from a WebP file. */
    private static function stripWebp(string $data): string
    {
        $out = '';
        for ($at = 12; $at + 8 <= strlen($data); $at += $length) {
            $type = substr($data, $at, 4);
            $size = unpack('V', substr($data, $at + 4, 4))[1];
            $length = 8 + $size + ($size & 1);
            if ($type === 'EXIF' || $type === 'XMP ') {
                continue;
            }
            $chunk = substr($data, $at, $length);
            if ($type === 'VP8X' && strlen($chunk) > 8) {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
            }
            $out .= $chunk;
        }
        return 'RIFF' . pack('V', strlen($out) + 4) . 'WEBP' . $out;
    }

    private function probe(string $path, string $ext): array
    {
        $format = $ext === '.webm' ? 'matroska' : 'mov';
        $json = self::exec(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file', '-f', $format, '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height', '-of', 'json', $path]);
        $stream = json_decode((string) $json, true)['streams'][0] ?? null;
        if (!$stream) {
            throw new UserError(__('That video could not be read.'));
        }
        return [(int) $stream['width'], (int) $stream['height']];
    }

    /** Runs a program without a shell. Returns its output, or null if it failed. */
    private static function exec(array $command): ?string
    {
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) {
            return null;
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        return proc_close($process) === 0 ? $output : null;
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => round($bytes / 1048576, 2) . ' MB',
            $bytes >= 1024 => round($bytes / 1024) . ' KB',
            default => "$bytes B",
        };
    }
}
