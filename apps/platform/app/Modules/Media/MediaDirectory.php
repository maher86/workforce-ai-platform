<?php

namespace App\Modules\Media;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCreateDirectory;
use RuntimeException;
use Throwable;

final class MediaDirectory
{
    public static function ensure(string $path): void
    {
        $disk = Storage::disk('reports');
        try {
            $disk->makeDirectory($path);
        } catch (UnableToCreateDirectory) {
            // Flysystem's explicit createDirectory can race with another request:
            // is_dir was false, then the other process completed mkdir first.
            try {
                $createdByAnotherRequest = $disk->directoryExists($path);
            } catch (Throwable) {
                $createdByAnotherRequest = false;
            }
            if (! $createdByAnotherRequest) {
                throw new RuntimeException('media_directory_unavailable');
            }
        }
    }
}
