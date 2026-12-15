<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

class UploadAvatarRequest extends FormRequest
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
        $maxKb = (int) config('social.avatar.max_kb', 2048);

        return [
            'avatar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKb],
            'avatar_base64' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->hasFile('avatar') && ! $this->filled('avatar_base64')) {
                $validator->errors()->add('avatar', 'Unggah berkas avatar atau kirim avatar_base64.');
            }
        });
    }
}
