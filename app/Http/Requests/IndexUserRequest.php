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

    /**
     * Search terms are trimmed and blank entries dropped, so an empty or
     * whitespace-only term never matches every account or widens an OR.
     */
    protected function prepareForValidation(): void
    {
        $this->normalizeMultiValueFilters();

        if (! array_key_exists('search', $this->all())) {
            return;
        }

        $search = $this->input('search');

        if ($search === null) {
            $this->forgetFilter('search');

            return;
        }

        $terms = array_values(array_filter(
            array_map(
                fn (mixed $term): mixed => is_string($term) ? trim($term) : $term,
                (array) $search,
            ),
            fn (mixed $term): bool => $term !== null && $term !== '',
        ));

        if ($terms === []) {
            $this->forgetFilter('search');

            return;
        }

        $this->merge(['search' => $terms]);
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
