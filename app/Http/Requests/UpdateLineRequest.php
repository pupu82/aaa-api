<?php

namespace App\Http\Requests;

use App\Models\Line;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateLineRequest extends FormRequest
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
        $line = $this->route('line');
        $lineId = $line instanceof Line ? $line->id : $line;
        $plantId = $this->input('plant_id', $line instanceof Line ? $line->plant_id : null);

        return [
            'plant_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('plants', 'id')->whereNull('deleted_at'),
            ],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('lines', 'code')
                    ->where(fn ($query) => $query->where('plant_id', $plantId))
                    ->ignore($lineId)
                    ->whereNull('deleted_at'),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Moving a line to another plant must not collide with that plant's codes,
     * even when the request does not send `code`.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $line = $this->route('line');

            if ($this->has('code') || ! $this->has('plant_id') || ! $line instanceof Line) {
                return;
            }

            if ($validator->errors()->hasAny(['plant_id', 'code'])) {
                return;
            }

            $conflict = Line::query()
                ->where('plant_id', $this->input('plant_id'))
                ->where('code', $line->code)
                ->whereKeyNot($line->getKey())
                ->exists();

            if ($conflict) {
                $validator->errors()->add('code', 'The code has already been taken.');
            }
        });
    }
}
