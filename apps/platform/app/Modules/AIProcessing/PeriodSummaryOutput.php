<?php

namespace App\Modules\AIProcessing;

use Illuminate\Support\Facades\Validator;
use RuntimeException;

final class PeriodSummaryOutput
{
    /** @return array<string,mixed> */
    public static function schema(): array
    {
        $string = ['type' => 'string'];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['activities', 'uncertainties'], 'properties' => [
            'activities' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['description', 'evidence_id', 'quote'], 'properties' => ['description' => $string, 'evidence_id' => $string, 'quote' => $string]]],
            'uncertainties' => ['type' => 'array', 'items' => $string],
        ]];
    }

    /** @param array<string,mixed> $payload
     * @param  array<string,string>  $sources
     */
    public static function validate(array $payload, array $sources): void
    {
        Validator::make($payload, ['activities' => 'present|array|max:40', 'activities.*' => 'array:description,evidence_id,quote', 'activities.*.description' => 'required|string|max:1200', 'activities.*.evidence_id' => 'required|string|max:160', 'activities.*.quote' => 'required|string|max:3000', 'uncertainties' => 'present|array|max:20', 'uncertainties.*' => 'string|max:1200'])->validate();
        foreach ($payload['activities'] as $activity) {
            if (! isset($sources[$activity['evidence_id']]) || ! str_contains($sources[$activity['evidence_id']], $activity['quote'])) {
                throw new RuntimeException('summary_unsupported_evidence');
            }
        }
    }
}
