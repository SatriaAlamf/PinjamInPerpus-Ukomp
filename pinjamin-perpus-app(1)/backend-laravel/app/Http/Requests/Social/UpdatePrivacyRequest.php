<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrivacyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string,mixed>
     */
    public function rules(): array
    {
        $three = ['public', 'followers', 'private'];
        $four = ['public', 'unlisted', 'followers', 'private'];

        return [
            'collection_visibility' => ['sometimes', Rule::in($three)],
            'ratings_visibility' => ['sometimes', Rule::in($three)],
            'followers_list_visibility' => ['sometimes', Rule::in($three)],
            'following_list_visibility' => ['sometimes', Rule::in($three)],
            'lists_default_visibility' => ['sometimes', Rule::in($four)],
            'allow_mentions' => ['sometimes', 'boolean'],
            'hide_from_search' => ['sometimes', 'boolean'],
        ];
    }
}
