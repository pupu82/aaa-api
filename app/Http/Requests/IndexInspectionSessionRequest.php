<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesMultiValueFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexInspectionSessionRequest extends FormRequest
{
    use NormalizesMultiValueFilters;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'array', 'min:1', 'max:10'],
            'status.*' => ['string'],
            'team_id' => ['sometimes', 'array', 'min:1', 'max:50'],
            'team_id.*' => ['integer', Rule::exists('teams', 'id')->whereNull('deleted_at')],
            'plant_id' => ['sometimes', 'array', 'min:1', 'max:20'],
            'plant_id.*' => ['integer', Rule::exists('plants', 'id')->whereNull('deleted_at')],
            'part_type_id' => ['sometimes', 'array', 'min:1', 'max:50'],
            'part_type_id.*' => ['integer', Rule::exists('part_types', 'id')->whereNull('deleted_at')],
            'part_type_ids' => ['sometimes', 'array', 'min:1', 'max:50'],
            'part_type_ids.*' => ['integer', Rule::exists('part_types', 'id')->whereNull('deleted_at')],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeMultiValueFilters();

        // Blank values for array filters are ignored
        $arrayFilterKeys = ['team_id', 'plant_id', 'part_type_ids', 'part_type_id', 'status'];
        foreach ($arrayFilterKeys as $key) {
            if ($this->has($key) && is_array($this->input($key))) {
                $terms = array_filter($this->input($key), fn ($v) => ! empty($v) && $v !== '');
                if ($terms === []) {
                    $this->forgetFilter($key);
                } else {
                    $this->merge([$key => array_values($terms)]);
                }
            }
        }
    }

    protected function arrayFilterKeys(): array
    {
        return ['status', 'team_id', 'plant_id', 'part_type_id', 'part_type_ids'];
    }

    /**
     * Remove a filter from both the query string and the request body.
     */
    private function forgetFilter(string $key): void
    {
        $this->query->remove($key);
        $this->request->remove($key);
    }
}
