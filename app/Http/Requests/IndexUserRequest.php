<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Requests\Concerns\NormalizesMultiValueFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
    use NormalizesMultiValueFilters;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'array', 'min:1', 'max:20'],
            'search.*' => ['string', 'max:100'],
            'status' => ['sometimes', 'array', 'min:1', 'max:3'],
            'status.*' => [Rule::enum(UserStatus::class)],
            'role' => ['sometimes', 'array', 'min:1', 'max:3'],
            'role.*' => [Rule::enum(Role::class)],
            'team_id' => ['sometimes', 'array', 'min:1', 'max:50'],
            'team_id.*' => ['integer', Rule::exists('teams', 'id')->whereNull('deleted_at')],
            'plant_id' => ['sometimes', 'array', 'min:1', 'max:20'],
            'plant_id.*' => ['integer', Rule::exists('plants', 'id')->whereNull('deleted_at')],
        ];
    }

    protected function arrayFilterKeys(): array
    {
        return ['search', 'status', 'role', 'team_id', 'plant_id'];
    }
}
