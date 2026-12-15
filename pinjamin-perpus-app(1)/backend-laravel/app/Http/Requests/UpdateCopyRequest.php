<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCopyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'location_id' => [
                'nullable',
                'integer',
                Rule::exists('locations', 'id')->where('is_active', true),
            ],
            'acquired_at' => ['nullable', 'date', 'before_or_equal:today'],
            'acquisition_source' => ['nullable', Rule::in(['purchase', 'donation', 'transfer', 'other'])],
            'acquisition_price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'replacement_price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:500'],

            // Field imutabel: ditolak eksplisit (ADR-014), bukan diabaikan diam-diam.
            'copy_code' => ['prohibited'],
            'ulid' => ['prohibited'],
            'book_id' => ['prohibited'],
            'copy_seq' => ['prohibited'],
            'circulation_status' => ['prohibited'],
            'condition' => ['prohibited'],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'copy_code.prohibited' => 'copy_code tidak dapat diubah (IMMUTABLE_FIELD).',
            'ulid.prohibited' => 'ulid tidak dapat diubah (IMMUTABLE_FIELD).',
            'book_id.prohibited' => 'book_id tidak dapat diubah (IMMUTABLE_FIELD).',
            'copy_seq.prohibited' => 'copy_seq tidak dapat diubah (IMMUTABLE_FIELD).',
            'circulation_status.prohibited' => 'circulation_status harus diubah lewat endpoint transisi.',
            'condition.prohibited' => 'condition harus diubah lewat endpoint kondisi.',
        ];
    }
}
