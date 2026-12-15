<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Services\Social\CommunityNotificationService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Preferensi notifikasi per kategori (N-05 versi mobile/user-level).
 */
class NotificationPreferenceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly CommunityNotificationService $notifications) {}

    public function show(Request $request)
    {
        return $this->successResponse($this->payload($request), 'OK');
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'categories' => ['sometimes', 'array'],
            'categories.*.in_app' => ['sometimes', 'boolean'],
            'categories.*.push' => ['sometimes', 'boolean'],
            'categories.*.email' => ['sometimes', 'boolean'],
            'channels' => ['sometimes', 'array'],
            'channels.in_app' => ['sometimes', 'boolean'],
            'channels.push' => ['sometimes', 'boolean'],
            'channels.email' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['channels'])) {
            $this->updateChannels($request, $validated['channels']);
        }

        if (isset($validated['categories'])) {
            $this->notifications->updateCategoryPreferences(
                $request->user(),
                $validated['categories'],
            );
        }

        return $this->successResponse($this->payload($request), 'Preferensi notifikasi diperbarui');
    }

    /**
     * @return array<string,mixed>
     */
    private function payload(Request $request): array
    {
        $user = $request->user();

        $global = DB::table('notification_preferences')
            ->where('user_id', $user->id)
            ->first();

        return [
            'channels' => [
                'in_app' => (bool) ($global->in_app_enabled ?? true),
                'push' => (bool) ($global->push_enabled ?? true),
                'email' => (bool) ($global->email_enabled ?? false),
            ],
            'categories' => $this->notifications->categoryPreferences($user),
        ];
    }

    /**
     * @param  array<string,bool>  $channels
     */
    private function updateChannels(Request $request, array $channels): void
    {
        $user = $request->user();

        $existing = DB::table('notification_preferences')->where('user_id', $user->id)->first();

        $payload = [];

        foreach (['in_app' => 'in_app_enabled', 'push' => 'push_enabled', 'email' => 'email_enabled'] as $key => $column) {
            if (array_key_exists($key, $channels)) {
                $payload[$column] = (bool) $channels[$key];
            }
        }

        if ($payload === []) {
            return;
        }

        $payload['updated_at'] = now();

        if ($existing) {
            DB::table('notification_preferences')->where('id', $existing->id)->update($payload);

            return;
        }

        DB::table('notification_preferences')->insert(array_merge($payload, [
            'user_id' => $user->id,
            'member_id' => $user->member?->id,
            'created_at' => now(),
        ]));
    }
}
