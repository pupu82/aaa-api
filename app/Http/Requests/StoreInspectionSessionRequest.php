<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Sample;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInspectionSessionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Samples may span part types, but the primary part type must be
     * represented. Inspectors are validated against the chosen team.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'team_id' => [
                'required',
                'integer',
                Rule::exists('teams', 'id')->whereNull('deleted_at'),
            ],
            'part_type_id' => [
                'sometimes',
                'integer',
                Rule::exists('part_types', 'id')->whereNull('deleted_at'),
            ],
            'part_type_ids' => [
                'sometimes',
                'array',
                'min:1',
                'max:50'],
            'part_type_ids.*' => ['integer', Rule::exists('part_types', 'id')->whereNull('deleted_at')],
            'session_date' => ['required', 'date'],
            'response_time_limit_ms' => [
                'sometimes',
                'integer',
                'min:'.config('aaa.inspection.response_time_limit_min_ms'),
                'max:'.config('aaa.inspection.response_time_limit_max_ms'),
            ],
            'sample_ids' => ['required', 'array', 'min:1'],
            'sample_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('samples', 'id')->whereNull('deleted_at'),
            ],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => [
                'string',
                'distinct',
                Rule::exists('users', 'uuid')
                    ->whereNull('deleted_at')
                    ->where('role', Role::Inspector->value)
                    ->where('status', UserStatus::Active->value)
                    ->where('team_id', $this->input('team_id')),
            ],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $partTypeIds = $this->input('part_type_ids');
                if ($partTypeIds === null) {
                    $partTypeIds = [$this->input('part_type_id')];
                }

                $partTypeIds = array_filter($partTypeIds);
                if (empty($partTypeIds)) {
                    $validator->errors()->add('part_type_ids', 'At least one part type must be specified.');

                    return;
                }

                $partTypeIds = array_map('intval', $partTypeIds);
                $partTypeIds = array_unique($partTypeIds);

                $sampleIds = $this->input('sample_ids', []);
                if (empty($sampleIds)) {
                    return;
                }

                // When part_type_ids is not explicitly provided, samples may span
                // multiple part types; the pivot records their real part types.
                if (! $this->has('part_type_ids')) {
                    return;
                }

                $samples = Sample::query()
                    ->whereIn('id', $sampleIds)
                    ->whereIn('part_type_id', $partTypeIds);

                if ($samples->count() !== count($sampleIds)) {
                    $validator->errors()->add('sample_ids', 'All selected samples must belong to at least one of the specified part types.');
                }
            },
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $primaryPartTypeId = $this->input('part_type_id');
                if ($primaryPartTypeId === null && $this->has('part_type_ids')) {
                    $primaryPartTypeId = $this->input('part_type_ids.0');
                }

                if ($primaryPartTypeId === null) {
                    return;
                }

                $sampleIds = $this->input('sample_ids', []);
                if (empty($sampleIds)) {
                    return;
                }

                $hasPrimarySample = Sample::query()
                    ->whereIn('id', $sampleIds)
                    ->where('part_type_id', $primaryPartTypeId)
                    ->exists();

                if (! $hasPrimarySample) {
                    $validator->errors()->add('sample_ids', 'At least one sample must belong to the primary part type.');
                }
            },
        ];
    }
}
