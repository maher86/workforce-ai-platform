<?php

namespace App\Modules\Media;

use App\Modules\Reporting\ReportMedia;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class TrackingResult
{
    /** @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public static function validate(VideoTrackingRun $run, array $result): array
    {
        $data = Validator::make($result, ['schema' => 'required|in:tracking-v1', 'kind' => 'required|in:hands,object', 'duration_ms' => 'required|integer|min:1|max:60100', 'step_ms' => 'required|integer|min:150|max:250',
            'samples' => 'required|array|min:1|max:401', 'samples.*.t' => 'required|integer|min:0|max:60000', 'samples.*.hands' => 'present|array|max:2',
            'samples.*.hands.*' => 'array|size:21', 'samples.*.hands.*.*' => 'array|size:2', 'samples.*.hands.*.*.*' => 'numeric|min:0|max:1',
            'samples.*.box' => 'present|nullable|array|size:4', 'samples.*.box.*' => 'numeric|min:0|max:1', 'samples.*.both' => 'required|boolean'])->validate();
        if ($data['kind'] !== $run->kind) {
            throw new RuntimeException('tracking_kind_mismatch');
        }
        $duration = (float) ReportMedia::query()->where('tenant_id', $run->tenant_id)->where('report_id', $run->report_id)->whereKey($run->media_id)->value('duration');
        if ($duration <= 0 || abs($data['duration_ms'] - $duration * 1000) > 250) {
            throw new RuntimeException('tracking_source_duration_mismatch');
        }
        $last = -1;
        $covered = 0;
        $samples = [];
        foreach ($data['samples'] as $sample) {
            if ($sample['t'] <= $last || $sample['t'] >= $data['duration_ms'] || ($last < 0 && $sample['t'] !== 0) || ($last >= 0 && $data['step_ms'] !== $sample['t'] - $last)) {
                throw new RuntimeException('tracking_intervals_invalid');
            }
            $both = $run->kind === 'hands' && count($sample['hands']) === 2;
            if ((bool) $sample['both'] !== $both) {
                throw new RuntimeException('tracking_evidence_mismatch');
            }
            if ($sample['box'] !== null && ($run->kind !== 'object' || $sample['t'] < ($run->options['start_ms'] ?? 0) || $sample['box'][2] <= 0 || $sample['box'][3] <= 0 || $sample['box'][0] + $sample['box'][2] > 1.000001 || $sample['box'][1] + $sample['box'][3] > 1.000001)) {
                throw new RuntimeException('tracking_box_invalid');
            }
            if ($run->kind === 'object' && $sample['hands'] !== []) {
                throw new RuntimeException('tracking_evidence_mismatch');
            }
            $covered += $both ? min($data['step_ms'], $data['duration_ms'] - $sample['t']) : 0;
            $samples[] = ['t' => (int) $sample['t'], 'hands' => $sample['hands'], 'box' => $sample['box'], 'both' => $both];
            $last = $sample['t'];
        }
        if ($last + $data['step_ms'] < $data['duration_ms']) {
            throw new RuntimeException('tracking_incomplete_video');
        }
        $percentage = $run->kind === 'hands' ? floor(10000 * $covered / $data['duration_ms']) / 100 : null;

        return ['schema' => 'tracking-v1', 'kind' => $run->kind, 'duration_ms' => (int) $data['duration_ms'], 'step_ms' => (int) $data['step_ms'],
            'coverage_percent' => $percentage, 'accepted' => $percentage === null ? null : $covered * 100 >= $data['duration_ms'] * 80,
            'threshold_percent' => 80, 'samples' => $samples, 'method' => 'mediapipe-hand-landmarker-cpu/opencv-csrt-v1', 'measurement' => 'sampled-both-hands-detected-not-completion'];
    }
}
