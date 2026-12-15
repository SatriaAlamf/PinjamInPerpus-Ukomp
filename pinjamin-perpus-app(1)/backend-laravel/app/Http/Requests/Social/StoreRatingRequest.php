<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

class StoreRatingRequest extends FormRequest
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
            'rating' => ['required', 'numeric', 'min:0.5', 'max:5', function ($attribute, $value, $fail) {
                if (round((float) $value * 2) != (float) $value * 2) {
                    $fail('Rating harus kelipatan 0.5.');
                }
            }],
        ];
    }
}
