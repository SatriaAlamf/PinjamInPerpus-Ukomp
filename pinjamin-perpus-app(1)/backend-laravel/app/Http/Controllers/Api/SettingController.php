<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    use ApiResponse;

    /**
     * Get all settings
     */
    public function index()
    {
        $settings = Setting::getAll();

        return $this->successResponse($settings);
    }

    /**
     * Get a specific setting
     */
    public function show($key)
    {
        $value = Setting::get($key);

        if ($value === null) {
            return $this->notFoundResponse('Setting tidak ditemukan');
        }

        return $this->successResponse([
            'key' => $key,
            'value' => $value,
        ]);
    }

    /**
     * Update a setting
     */
    public function update(Request $request, $key)
    {
        $request->validate([
            'value' => 'required',
        ]);

        Setting::set($key, $request->value);

        return $this->successResponse([
            'key' => $key,
            'value' => $request->value,
        ], 'Setting berhasil diperbarui');
    }

    /**
     * Update multiple settings at once
     */
    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'settings' => 'required|array',
            'settings.*.key' => 'required|string',
            'settings.*.value' => 'required',
        ]);

        foreach ($request->settings as $setting) {
            Setting::set($setting['key'], $setting['value']);
        }

        return $this->successResponse(Setting::getAll(), 'Settings berhasil diperbarui');
    }

    /**
     * Get library info settings (public)
     */
    public function libraryInfo()
    {
        $infoKeys = [
            'library_name',
            'library_address',
            'library_phone',
            'library_email',
            'library_logo',
            'opening_hours',
        ];

        $info = [];
        foreach ($infoKeys as $key) {
            $info[$key] = Setting::get($key);
        }

        return $this->successResponse($info);
    }

    /**
     * Get borrowing rules settings (public)
     */
    public function borrowingRules()
    {
        $ruleKeys = [
            'fine_per_day',
            'fine_grace_days',
            'max_fine_per_book',
            'fine_due_days',
            'fine_allow_partial_payment',
            'fine_damage_mode',
            'fine_damage_percentage',
            'fine_lost_mode',
            'fine_damaged',
            'fine_lost',
            'max_extensions',
            'extension_days',
        ];

        // Member type specific rules
        $memberTypeRules = [
            'Siswa' => [
                'max_books' => 2,
                'borrow_duration' => 7,
            ],
            'Mahasiswa' => [
                'max_books' => 3,
                'borrow_duration' => 14,
            ],
            'Dosen' => [
                'max_books' => 5,
                'borrow_duration' => 30,
            ],
            'Umum' => [
                'max_books' => 2,
                'borrow_duration' => 7,
            ],
        ];

        $rules = [];
        foreach ($ruleKeys as $key) {
            $rules[$key] = Setting::get($key);
        }

        $rules['member_type_rules'] = $memberTypeRules;

        return $this->successResponse($rules);
    }

    /**
     * Reset settings to default
     */
    public function resetToDefault()
    {
        $defaults = [
            'library_name' => 'PinjamIn Perpus',
            'library_address' => 'Jl. Perpustakaan No. 1',
            'library_phone' => '021-12345678',
            'library_email' => 'info@pinjaminperpus.com',
            'fine_per_day' => '1000',
            'fine_grace_days' => '0',
            'max_fine_per_book' => '50000',
            'fine_due_days' => '14',
            'fine_allow_partial_payment' => '0',
            'fine_damage_mode' => 'fixed',
            'fine_damage_percentage' => '50',
            'fine_lost_mode' => 'replacement_cost',
            'fine_damaged' => '50000',
            'fine_lost' => '100000',
            'max_extensions' => '2',
            'extension_days' => '7',
            'opening_hours' => 'Senin-Jumat: 08:00-17:00, Sabtu: 08:00-12:00',
        ];

        foreach ($defaults as $key => $value) {
            Setting::set($key, $value);
        }

        return $this->successResponse(Setting::getAll(), 'Settings berhasil direset ke default');
    }
}
