<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

class AddListBooksRequest extends FormRequest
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
            'book_ids' => ['required', 'array', 'min:1', 'max:100'],
            'book_ids.*' => ['integer', 'exists:books,id'],
            'strict' => ['sometimes', 'boolean'],
        ];
    }
}
