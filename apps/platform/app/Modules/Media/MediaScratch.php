<?php

namespace App\Modules\Media;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

final class MediaScratch
{
    public readonly string $root;

    private int $bytes = 0;

    public function __construct()
    {
        $base = (string) config('media.scratch');
        if (! is_dir($base) && ! mkdir($base, 0700, true) && ! is_dir($base)) {
            throw new RuntimeException('media_scratch_unavailable');
        }
        $this->root = $base.'/'.Str::uuid();
        if (! mkdir($this->root, 0700)) {
            throw new RuntimeException('media_scratch_unavailable');
        }
    }

    public function localize(string $reference): string
    {
        [$disk, $key] = app(MediaStore::class)->resolve($reference);
        $target = $this->root.'/'.Str::uuid().'.'.pathinfo($key, PATHINFO_EXTENSION);
        $input = $disk->readStream($key);
        if (! is_resource($input)) {
            throw new RuntimeException('media_read_failed');
        }
        $output = null;
        try {
            $output = fopen($target, 'xb');
            if ($output === false) {
                throw new RuntimeException('media_scratch_unavailable');
            }
            chmod($target, 0600);
            $start = hrtime(true);
            $size = 0;
            while (! feof($input)) {
                $chunk = fread($input, 65536);
                if ($chunk === false || ($chunk === '' && ! feof($input))) {
                    throw new RuntimeException('media_read_failed');
                }
                $size += strlen($chunk);
                $this->bytes += strlen($chunk);
                if ($size > MediaStore::MAX_BYTES || $this->bytes > 96 * 1024 * 1024 || (hrtime(true) - $start) / 1e9 > 30) {
                    throw new RuntimeException('media_scratch_limit');
                }
                if (fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('media_scratch_unavailable');
                }
            }
        } finally {
            fclose($input);
            if (is_resource($output)) {
                fclose($output);
            }
        }

        return $target;
    }

    public function close(): void
    {
        if (is_dir($this->root) && ! File::deleteDirectory($this->root)) {
            throw new RuntimeException('media_scratch_cleanup_failed');
        }
    }
}
