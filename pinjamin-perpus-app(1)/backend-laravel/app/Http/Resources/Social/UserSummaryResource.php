<?php

namespace App\Http\Resources\Social;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris pengguna ringkas (followers/following/requests/blocked/muted).
 */
class UserSummaryResource extends JsonResource
{
    /**
     * @param  array<string,mixed>  $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data);
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(Request $request): array
    {
        return (array) $this->resource;
    }
}
