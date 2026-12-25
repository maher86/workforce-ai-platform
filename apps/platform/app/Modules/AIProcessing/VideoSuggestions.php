<?php

namespace App\Modules\AIProcessing;

use App\Modules\Reporting\Report;
use App\Modules\Reporting\ReportMedia;
use App\Modules\Reporting\ReportVideoAsset;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class VideoSuggestions
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $string = ['type' => 'string'];
        $nullable = ['type' => ['string', 'null']];
        $fields = ['name' => $string, 'kind' => ['type' => 'string', 'enum' => ['part', 'consumable', 'tool', 'unclear']],
            'evidence_ids' => ['type' => 'array', 'items' => $string], 'quantity' => $nullable, 'quantity_quote' => $nullable,
            'status' => ['type' => 'string', 'enum' => ['visible', 'mentioned', 'planned', 'reported_use', 'reported_removal', 'unclear']], 'action_quote' => $nullable, 'notes' => $string];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['items', 'uncertainties'], 'properties' => [
            'items' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields]],
            'uncertainties' => ['type' => 'array', 'items' => $string],
        ]];
    }

    /** @param array<string, mixed> $payload */
    public static function validate(Report $report, array $payload, ReportPipeline $pipeline): void
    {
        Validator::make($payload, [
            'items' => 'present|array|max:12', 'items.*' => 'array:name,kind,evidence_ids,quantity,quantity_quote,status,action_quote,notes',
            'items.*.name' => 'required|string|max:120|distinct:ignore_case', 'items.*.kind' => 'required|in:part,consumable,tool,unclear',
            'items.*.evidence_ids' => 'required|array|min:1|max:6', 'items.*.evidence_ids.*' => 'required|string|max:80',
            'items.*.quantity' => 'present|nullable|string|max:80', 'items.*.quantity_quote' => 'present|nullable|string|max:500',
            'items.*.status' => 'required|in:visible,mentioned,planned,reported_use,reported_removal,unclear', 'items.*.action_quote' => 'present|nullable|string|max:500',
            'items.*.notes' => 'present|nullable|string|max:600', 'uncertainties' => 'present|array|max:12', 'uncertainties.*' => 'string|max:600',
        ])->validate();
        $sources = $pipeline->sources($report);
        $videoIds = ReportMedia::query()->where('tenant_id', $report->tenant_id)->where('report_id', $report->id)->whereNull('retired_at')->where('kind', 'video')->pluck('id');
        $frames = ReportVideoAsset::query()->where('tenant_id', $report->tenant_id)->where('report_id', $report->id)->whereIn('media_id', $videoIds)->where('kind', 'like', 'frame-%')->pluck('id')->map(fn ($id) => 'frame:'.$id)->all();
        foreach ($payload['items'] as $item) {
            $text = [];
            foreach ($item['evidence_ids'] as $reference) {
                if (! array_key_exists($reference, $sources) && ! in_array($reference, $frames, true)) {
                    throw new RuntimeException('unknown_video_evidence');
                }
                if (array_key_exists($reference, $sources)) {
                    $text[] = $sources[$reference];
                }
            }
            $supported = fn ($quote) => is_string($quote) && trim($quote) !== '' && count(array_filter($text, fn ($source) => str_contains($source, $quote))) > 0;
            foreach (['quantity_quote', 'action_quote'] as $field) {
                if ($item[$field] !== null && ! $supported($item[$field])) {
                    throw new RuntimeException('unsupported_video_quote');
                }
            }
            if ($item['status'] === 'visible' && array_intersect($item['evidence_ids'], $frames) === []) {
                throw new RuntimeException('missing_visual_video_evidence');
            }
            if ($item['status'] === 'mentioned' && $text === []) {
                throw new RuntimeException('missing_spoken_video_evidence');
            }
            if ($item['quantity'] !== null && (trim($item['quantity']) === '' || ! $supported($item['quantity_quote']) || ! str_contains($item['quantity_quote'], $item['quantity']))) {
                throw new RuntimeException('unsupported_video_quantity');
            }
            if (in_array($item['status'], ['planned', 'reported_use', 'reported_removal'], true) && ! $supported($item['action_quote'])) {
                throw new RuntimeException('unsupported_video_action');
            }
        }
    }
}
