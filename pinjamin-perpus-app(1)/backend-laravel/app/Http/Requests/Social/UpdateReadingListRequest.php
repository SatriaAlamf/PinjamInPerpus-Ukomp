<?php

namespace App\Http\Requests\Social;

use App\Models\ReadingList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReadingListRequest extends FormRequest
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
            'title' => ['sometimes', 'string', 'min:3', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'visibility' => ['sometimes', 'string', Rule::in(ReadingList::VISIBILITIES)],
            'allow_comments' => ['sometimes', 'boolean'],
            'allow_copy' => ['sometimes', 'boolean'],
            'allow_save' => ['sometimes', 'boolean'],
        ];
    }
}
