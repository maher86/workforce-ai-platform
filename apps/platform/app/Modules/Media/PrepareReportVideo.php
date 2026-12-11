<?php

namespace App\Modules\Media;

use App\Modules\AIProcessing\StageResult;
use App\Modules\Identity\Tenant;
use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportStorage;
use App\Modules\Reporting\ReportVideoAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class PrepareReportVideo
{
    // Called only by the source-version guarded job while holding its report lock.
    public function execute(Report $report, int $mediaId): StageResult
    {
        $media = ReportMedia::query()->where('tenant_id', $report->tenant_id)->where('report_id', $report->id)->whereNull('retired_at')->where('kind', 'video')->findOrFail($mediaId);
        $existing = ReportVideoAsset::query()->where('tenant_id', $report->tenant_id)->where('report_id', $report->id)->where('media_id', $mediaId)->get();
        if ($existing->isNotEmpty()) {
            return new StageResult(['assets' => $existing->pluck('id')->all()], 'ffmpeg-video-v1', [], 'local');
        }
        $disk = Storage::disk('reports');
        $folder = $report->tenant_id.'/'.$report->id.'/video-'.Str::uuid();
        $disk->makeDirectory($folder);
        $paths = [];
        $assets = [];
        $start = hrtime(true);
        try {
            $source = $disk->path($media->path);
            $metadata = AcceptVideo::probe($source);
            $hasAudio = count(array_filter($metadata['streams'] ?? [], fn ($stream) => ($stream['codec_type'] ?? '') === 'audio')) > 0;
            $playback = $folder.'/playback.mp4';
            $paths[] = $playback;
            $this->run(['ffmpeg', '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-threads', '1', '-filter_threads', '1', '-i', $source,
                '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-t', '60', '-vf', "scale=w='min(1280,iw)':h='min(720,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1", '-r', '24',
                '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '27', '-maxrate', '2500k', '-bufsize', '5000k', '-threads', '1', '-c:a', 'aac', '-ac', '1', '-ar', '24000', '-b:a', '64k', '-movflags', '+faststart', '-y', $disk->path($playback)], $start);
            $assets[] = ['kind' => 'playback', 'path' => $playback, 'mime' => 'video/mp4', 'offset_seconds' => 0];
            if ($hasAudio) {
                $audio = $folder.'/speech.m4a';
                $paths[] = $audio;
                $this->run(['ffmpeg', '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-threads', '1', '-i', $disk->path($playback), '-vn', '-c:a', 'copy', '-map_metadata', '-1', '-y', $disk->path($audio)], $start);
                $assets[] = ['kind' => 'audio', 'path' => $audio, 'mime' => 'audio/mp4', 'offset_seconds' => 0];
            }
            $duration = (float) $media->getAttribute('duration');
            $split = [];
            $filters = [];
            $frameOutputs = [];
            for ($i = 0; $i < 6; $i++) {
                $offset = round(max(0, $duration - 0.15) * $i / 5, 3);
                $frame = $folder.'/frame-'.$i.'.jpg';
                $paths[] = $frame;
                $split[] = '[v'.$i.']';
                $filters[] = '[v'.$i.']trim=start='.$offset.",setpts=PTS-STARTPTS,scale=w='min(768,iw)':h='min(768,ih)':force_original_aspect_ratio=decrease[f".$i.']';
                $frameOutputs = [...$frameOutputs, '-map', '[f'.$i.']', '-frames:v', '1', '-q:v', '4', '-threads', '1', $disk->path($frame)];
                $assets[] = ['kind' => 'frame-'.$i, 'path' => $frame, 'mime' => 'image/jpeg', 'offset_seconds' => $offset];
            }
            // Decode once for all six bounded samples, rather than opening six decoders.
            $filter = '[0:v]split=6'.implode('', $split).';'.implode(';', $filters);
            $this->run(['ffmpeg', '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-threads', '1', '-i', $disk->path($playback), '-filter_complex_threads', '1', '-filter_complex', $filter, '-y', ...$frameOutputs], $start);
            $bytes = 0;
            foreach ($assets as &$asset) {
                $asset['bytes'] = $disk->size($asset['path']);
                if ($asset['bytes'] < 1) {
                    throw new RuntimeException('video_empty_asset');
                }
                $bytes += $asset['bytes'];
            }
            unset($asset);
            if ($bytes > 32 * 1024 * 1024) {
                throw new RuntimeException('video_assets_limit');
            }
            $ids = DB::transaction(function () use ($report, $mediaId, $assets, $bytes): array {
                $tenant = Tenant::query()->lockForUpdate()->findOrFail($report->tenant_id);
                $current = Report::query()->where('tenant_id', $report->tenant_id)->findOrFail($report->id);
                if ($current->source_version !== $report->source_version || ReportStorage::bytes($tenant->id) + $bytes > $tenant->storage_limit_mb * 1024 * 1024) {
                    throw new RuntimeException('video_storage_or_version');
                }
                $ids = [];
                foreach ($assets as $asset) {
                    $ids[] = ReportVideoAsset::query()->create(['tenant_id' => $report->tenant_id, 'report_id' => $report->id, 'media_id' => $mediaId, ...$asset])->id;
                }

                return $ids;
            });

            return new StageResult(['assets' => $ids], 'ffmpeg-video-v1', [], 'local');
        } catch (Throwable $exception) {
            $disk->delete($paths);
            throw new RuntimeException($exception instanceof ProcessTimedOutException || $exception->getMessage() === 'video_preparation_timeout' ? 'video_preparation_timeout' : 'video_preparation_failed');
        }
    }

    /** @param list<string> $command */
    private function run(array $command, int $start): void
    {
        $remaining = 45 - (hrtime(true) - $start) / 1_000_000_000;
        if ($remaining <= 0) {
            throw new RuntimeException('video_preparation_timeout');
        }
        (new Process($command))->setTimeout($remaining)->mustRun();
    }
}
