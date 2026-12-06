<?php

namespace App\Modules\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class AcceptVideo
{
    public const MAX_BYTES = 50 * 1024 * 1024;

    public const MAX_SECONDS = 60;

    /** @return array<string, mixed> */
    public static function probe(string $path): array
    {
        $probe = new Process(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-show_entries', 'format=duration,format_name:stream=codec_type,width,height,avg_frame_rate,r_frame_rate', '-of', 'json', $path]);
        $probe->setTimeout(8)->mustRun();

        $metadata = json_decode($probe->getOutput(), true, 64, JSON_THROW_ON_ERROR);
        if ((float) ($metadata['format']['duration'] ?? 0) <= 0) {
            // Browser MediaRecorder WebM may omit a duration header; inspect packet timestamps without decoding.
            $packets = new Process(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-show_entries', 'packet=pts_time,duration_time', '-of', 'csv=p=0', $path]);
            $packets->setTimeout(8)->mustRun();
            $last = 0.0;
            $first = 0.0;
            foreach (explode("\n", $packets->getOutput()) as $packet) {
                $parts = explode(',', $packet);
                if (is_numeric($parts[0])) {
                    $first = min($first, (float) $parts[0]);
                    $last = max($last, (float) $parts[0] + (is_numeric($parts[1] ?? '') ? (float) $parts[1] : 0));
                }
            }
            $metadata['format']['duration'] = $last - $first;
        }

        return $metadata;
    }

    public function prepare(MediaInput $input): PreparedMedia
    {
        $target = '.incoming/'.Str::uuid().'.video';
        $disk = Storage::disk('reports');
        try {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($input->sourcePath);
            $size = filesize($input->sourcePath);
            if (! in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm', 'video/3gpp'], true) || $size === false || $size < 1 || $size > self::MAX_BYTES) {
                throw new \RuntimeException('invalid_video');
            }
            $metadata = self::probe($input->sourcePath);
            $duration = (float) ($metadata['format']['duration'] ?? 0);
            $streams = $metadata['streams'] ?? [];
            $videos = array_values(array_filter($streams, fn ($stream) => ($stream['codec_type'] ?? '') === 'video'));
            $audio = array_filter($streams, fn ($stream) => ($stream['codec_type'] ?? '') === 'audio');
            if (! is_finite($duration) || $duration <= 0 || $duration > self::MAX_SECONDS || count($videos) !== 1 || count($audio) > 1 || count($streams) !== 1 + count($audio)) {
                throw new \RuntimeException('invalid_video');
            }
            $width = (int) ($videos[0]['width'] ?? 0);
            $height = (int) ($videos[0]['height'] ?? 0);
            $rate = $videos[0]['avg_frame_rate'] ?? '0/0';
            if ($rate === '0/0') {
                $rate = $videos[0]['r_frame_rate'] ?? '0/1';
            }
            [$numerator, $denominator] = array_pad(explode('/', (string) $rate), 2, '1');
            $fps = (float) $denominator > 0 ? (float) $numerator / (float) $denominator : 0;
            if ($width < 1 || $height < 1 || max($width, $height) > 1920 || $width * $height > 1920 * 1080 || $fps <= 0 || $fps > 60) {
                throw new \RuntimeException('invalid_video');
            }
            $disk->makeDirectory('.incoming');
            $source = fopen($input->sourcePath, 'rb');
            if ($source === false) {
                throw new \RuntimeException('invalid_video');
            }
            try {
                if (! $disk->put($target, $source)) {
                    throw new \RuntimeException('video_unavailable');
                }
            } finally {
                fclose($source);
            }

            return new PreparedMedia($target, 'video', $mime, $size, (string) hash_file('sha256', $input->sourcePath), $duration);
        } catch (Throwable) {
            $disk->delete($target);
            throw ValidationException::withMessages(['media' => 'استخدم فيديو MP4 أو WebM أو MOV صالحًا، حتى دقيقة و50MB و1080p.']);
        }
    }
}
