<?php

namespace App\Http\Requests;

use App\Models\BookCopy;

class StoreBulkCopiesRequest extends StoreCopyRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'quantity' => ['required', 'integer', 'min:2', 'max:'.BookCopy::MAX_REGISTRATION_QUANTITY],
        ]);
    }
}
