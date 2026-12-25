<?php

namespace App\Modules\Media;

interface TrackingAnalyzer
{
    /** @param callable(): bool $current
     * @return array<string, mixed>
     */
    public function analyze(VideoTrackingRun $run, callable $current): array;
}
