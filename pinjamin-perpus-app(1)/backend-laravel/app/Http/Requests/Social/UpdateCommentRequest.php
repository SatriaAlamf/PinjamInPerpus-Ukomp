<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCommentRequest extends FormRequest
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
            'body' => ['sometimes', 'string', 'min:1', 'max:2000'],
            'is_spoiler' => ['sometimes', 'boolean'],
        ];
    }
}
