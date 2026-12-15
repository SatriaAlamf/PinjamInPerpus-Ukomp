<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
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
        return [
            'display_name' => ['sometimes', 'string', 'min:1', 'max:60'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:300'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('display_name')) {
            $this->merge(['display_name' => trim((string) $this->input('display_name'))]);
        }

        if ($this->has('bio')) {
            $bio = trim((string) $this->input('bio'));
            $this->merge(['bio' => $bio === '' ? null : $bio]);
        }
    }
}
