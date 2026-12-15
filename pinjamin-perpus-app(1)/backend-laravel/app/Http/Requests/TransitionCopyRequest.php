<?php

namespace App\Http\Requests;

use App\Enums\CopyCondition;
use App\Enums\CopyStatus;
use App\Enums\ReturnOutcome;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionCopyRequest extends FormRequest
{
    /** Aksi yang boleh dikirim ke endpoint transisi generik. */
    public const ACTIONS = [
        // Blueprint v1.0 §8.3: verify_label & retire dihapus dari transisi —
        // registrasi langsung operasional; pengeluaran lewat approval.
        'send_to_maintenance',
        'checkout',
        'checkin',
        'report_lost',
        'resolve_found',
        'complete_maintenance',
        'renew',
        'correct_return',
        'manual_correction',
    ];

    /**
     * Blueprint v1.0: verify_label dihapus dari daftar aksi.
     */
    public static function allowedActions(): array
    {
        return array_values(array_diff(self::ACTIONS, ['verify_label']));
    }

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(self::allowedActions())],
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm_code' => ['nullable', 'string', 'max:24'],
            'condition' => ['nullable', Rule::in(CopyCondition::acceptableValues())],
            'outcome' => ['nullable', Rule::enum(ReturnOutcome::class)],
            'to_status' => ['nullable', Rule::enum(CopyStatus::class)],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['string', 'max:255'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'metadata' => ['nullable', 'array'],
        ];
    }

    /** @return array<string,mixed> */
    public function context(): array
    {
        $user = $this->user();

        return [
            'actor_id' => $user?->id,
            'actor_role' => $user?->role,
            'reason' => $this->input('reason'),
            'confirm_code' => $this->input('confirm_code'),
            'condition' => $this->input('condition'),
            'outcome' => $this->input('outcome'),
            'to_status' => $this->input('to_status'),
            'photos' => $this->input('photos', []),
            'location_id' => $this->input('location_id'),
            'metadata' => $this->input('metadata', []),
        ];
    }
}
