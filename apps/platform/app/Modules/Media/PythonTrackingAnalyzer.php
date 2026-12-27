<?php

namespace App\Modules\Media;

use App\Modules\Reporting\ReportVideoAsset;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class PythonTrackingAnalyzer implements TrackingAnalyzer
{
    public function analyze(VideoTrackingRun $run, callable $current): array
    {
        $asset = ReportVideoAsset::query()->where('tenant_id', $run->tenant_id)->where('report_id', $run->report_id)->where('media_id', $run->media_id)->where('kind', 'playback')->firstOrFail();
        $scratch = new MediaScratch;
        try {
            $source = $scratch->localize($asset->path);
            $input = ['kind' => $run->kind, 'root' => $scratch->root, 'video' => $source, 'model' => (string) config('tracking.model'), 'options' => $run->options];
            $environment = array_fill_keys(array_keys(array_merge((array) getenv(), $_ENV, $_SERVER)), false);
            $environment = array_merge($environment, ['PATH' => (string) getenv('PATH'), 'HOME' => '/tmp', 'TMPDIR' => '/tmp', 'MPLCONFIGDIR' => '/tmp/tracking-mpl', 'LANG' => 'C.UTF-8', 'OMP_NUM_THREADS' => '1', 'OPENBLAS_NUM_THREADS' => '1', 'TF_NUM_INTRAOP_THREADS' => '1', 'TF_NUM_INTEROP_THREADS' => '1', 'OPENCV_FFMPEG_CAPTURE_OPTIONS' => 'threads;1']);
            $process = new Process([(string) config('tracking.python'), (string) config('tracking.script')], null, $environment);
            $process->setTimeout((float) config('tracking.timeout'))->setInput(json_encode($input, JSON_THROW_ON_ERROR));
            $output = '';
            $bytes = 0;
            $overflow = false;
            try {
                $process->start(function (string $type, string $chunk) use ($process, &$output, &$bytes, &$overflow): void {
                    $bytes += strlen($chunk);
                    $process->clearOutput();
                    $process->clearErrorOutput();
                    if ($overflow) {
                        return;
                    }
                    if ($bytes > RequestVideoTracking::MAX_BYTES) {
                        $overflow = true;
                        throw new RuntimeException('tracking_output_limit');
                    }
                    if ($type === Process::OUT) {
                        $output .= $chunk;
                    }
                });
                while ($process->isRunning()) {
                    if (! $current()) {
                        throw new RuntimeException('tracking_cancelled');
                    }
                    $process->checkTimeout();
                    usleep(250000);
                }
                if (! $process->isSuccessful()) {
                    throw new RuntimeException('tracking_process_failed');
                }

                return json_decode($output, true, 64, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                throw new RuntimeException('tracking_unavailable');
            } finally {
                if ($process->isRunning()) {
                    $process->stop(0.5);
                }
            }
        } finally {
            $scratch->close();
        }
    }
}
