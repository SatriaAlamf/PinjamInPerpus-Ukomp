<?php

namespace App\Http\Requests\Social;

use App\Models\UserBookEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertCollectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string,mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(UserBookEntry::STATUSES)],
            'is_favorite' => ['sometimes', 'boolean'],
        ];
    }
}
