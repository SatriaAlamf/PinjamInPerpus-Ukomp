<?php

/**
 * Worker untuk uji paralel MySQL staging.
 * Dipanggil oleh parallel_probe.php melalui proc_open.
 */

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$mode = $argv[1] ?? '';
$payload = json_decode($argv[2] ?? '{}', true) ?: [];

$result = ['mode' => $mode, 'ok' => false];

try {
    if ($mode === 'checkout') {
        $service = $app->make(App\Services\Circulation\CopyCheckoutService::class);
        $member = App\Models\Member::findOrFail($payload['member_id']);
        $actor = App\Models\User::find($payload['actor_id']);

        $service->checkout(
            $member,
            [['book_id' => $payload['book_id'], 'copy_code' => $payload['copy_code']]],
            $actor,
            $payload['key'] ?? null
        );

        $result['ok'] = true;
    } elseif ($mode === 'return') {
        $service = $app->make(App\Services\Circulation\LoanService::class);
        $borrowing = App\Models\Borrowing::findOrFail($payload['borrowing_id']);
        $actor = App\Models\User::find($payload['actor_id']);

        $service->returnLoan($borrowing, $payload['condition'] ?? 'good', $actor, 'web_staff');
        $result['ok'] = true;
    } elseif ($mode === 'register') {
        $service = $app->make(App\Services\Circulation\CopyRegistrationService::class);
        $actor = App\Models\User::find($payload['actor_id']);

        $out = $service->register((int) $payload['book_id'], [
            'quantity' => (int) ($payload['quantity'] ?? 1),
            'created_by' => $actor?->id,
            'actor_role' => $actor?->role,
        ]);

        $result['ok'] = true;
        $result['codes'] = array_map(fn ($c) => $c->copy_code, $out['copies']);
    }
} catch (Throwable $e) {
    $result['error'] = get_class($e);
    $result['message'] = $e->getMessage();
    $result['code'] = $e instanceof App\Exceptions\CopyTransitionException
        ? $e->errorCode
        : ($e instanceof Illuminate\Validation\ValidationException ? 'VALIDATION' : null);
}

echo json_encode($result).PHP_EOL;
