<?php

namespace App\Http;

use App\Modules\Media\MediaScratch;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class MediaResponse
{
    /** Only call after authorizing the report/profile and its attachment association. */
    public static function file(Request $request, string $reference, string $mime): BinaryFileResponse
    {
        $scratch = new MediaScratch;
        try {
            $path = $scratch->localize($reference);
            // Symfony implements single ranges, suffix ranges, HEAD and 416 on a bounded local copy.
            // The response owns cleanup until sendContent; terminate cleanup handles HEAD and exceptions.
            app()->terminating(fn () => $scratch->close());

            return response()->file($path, [
                'Content-Type' => $mime,
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
        } catch (Throwable) {
            $scratch->close();
            abort(503, 'Media temporarily unavailable.');
        }
    }
}
