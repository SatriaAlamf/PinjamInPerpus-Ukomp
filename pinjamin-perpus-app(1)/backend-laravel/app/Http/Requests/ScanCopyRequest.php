<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ScanCopyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            // QR eksemplar dicetak sebagai JSON ({type, copy_code, ulid, book_id})
            // sehingga batas 64 karakter menolak label asli dengan 422.
            'code' => ['required', 'string', 'max:512'],
        ];
    }
}
