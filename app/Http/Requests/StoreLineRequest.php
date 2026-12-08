<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plant_id' => [
                'required',
                'integer',
                Rule::exists('plants', 'id')->whereNull('deleted_at'),
            ],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('lines', 'code')
                    ->where(fn ($query) => $query->where('plant_id', $this->input('plant_id')))
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
