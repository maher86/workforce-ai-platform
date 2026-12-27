<?php

namespace App\Http;

use App\Modules\Media\MediaScratch;
use App\Modules\Media\MediaStore;
use DateTimeImmutable;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class MediaResponse
{
    /** Only call after authorizing the report/profile and its attachment association. */
    public static function file(Request $request, string $reference, string $mime): BinaryFileResponse
    {
        $scratch = new MediaScratch;
        try {
            [$disk, $key] = app(MediaStore::class)->resolve($reference);
            $modified = $disk->lastModified($key);
            $path = $scratch->localize($reference);
            $etag = hash_file('sha256', $path);
            if ($etag === false) {
                throw new RuntimeException('media_integrity_unavailable');
            }
            // Symfony implements single ranges, suffix ranges, HEAD and 416 on a bounded local copy.
            // The response owns cleanup until sendContent; terminate cleanup handles HEAD and exceptions.
            app()->terminating(fn () => $scratch->close());

            $response = response()->file($path, [
                'Content-Type' => $mime,
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ]);
            $response->setEtag($etag);
            $response->setLastModified((new DateTimeImmutable)->setTimestamp($modified));

            return $response->deleteFileAfterSend(true);
        } catch (Throwable) {
            $scratch->close();
            abort(503, 'Media temporarily unavailable.');
        }
    }
}
