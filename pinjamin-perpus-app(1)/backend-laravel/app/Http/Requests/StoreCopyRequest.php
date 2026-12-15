<?php

namespace App\Http\Requests;

use App\Enums\CopyCondition;
use App\Models\BookCopy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCopyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        // Blueprint v1.0 §7.3: field wajib selalu diwajibkan.
        return [
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'location_id' => [
                'required',
                'integer',
                Rule::exists('locations', 'id')->where('is_active', true),
            ],
            'condition' => ['nullable', Rule::in(CopyCondition::acceptableValues())],
            'acquired_at' => [
                'required',
                'date',
                'before_or_equal:today',
            ],
            'acquisition_source' => [
                'required',
                Rule::in(['purchase', 'donation', 'transfer', 'other']),
            ],
            'acquisition_price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'replacement_price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.BookCopy::MAX_REGISTRATION_QUANTITY],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'book_id.exists' => 'Buku tidak ditemukan.',
            'location_id.required' => 'Rak/lokasi wajib diisi.',
            'location_id.exists' => 'Lokasi tidak ditemukan atau tidak aktif.',
            'acquired_at.required' => 'Tanggal perolehan wajib diisi.',
            'acquired_at.before_or_equal' => 'Tanggal perolehan tidak boleh di masa depan.',
            'acquisition_source.required' => 'Sumber perolehan wajib diisi.',
            'condition.in' => 'Kondisi tidak dikenal. Gunakan good, fair, atau damaged.',
            'quantity.max' => 'Maksimal registrasi sekaligus adalah '.BookCopy::MAX_REGISTRATION_QUANTITY.' eksemplar.',
        ];
    }
}
