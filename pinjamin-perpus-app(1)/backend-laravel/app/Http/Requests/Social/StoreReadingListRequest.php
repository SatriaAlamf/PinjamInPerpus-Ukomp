<?php

namespace App\Http\Requests\Social;

use App\Models\ReadingList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReadingListRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['sometimes', 'string', Rule::in(ReadingList::VISIBILITIES)],
            'allow_comments' => ['sometimes', 'boolean'],
            'allow_copy' => ['sometimes', 'boolean'],
            'allow_save' => ['sometimes', 'boolean'],
        ];
    }
}
