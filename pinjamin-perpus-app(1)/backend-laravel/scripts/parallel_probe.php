<?php

/**
 * Uji konkurensi paralel nyata pada MySQL staging.
 *
 * Dua proses PHP terpisah (proc_open) mengeksekusi service yang sama pada
 * baris database yang sama. Dipakai untuk memvalidasi lock + unique index
 * yang tidak dapat diuji di SQLite.
 *
 * Jalankan:
 *   DB_DATABASE=pinjaminperpus_staging php parallel_probe.php
 */

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\User;
use App\Services\Circulation\CopyRegistrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$run = 'PAR-'.date('His').'-'.random_int(100, 999);
$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;

    if ($ok) {
        $pass++;
        echo "PASS  {$label}".($detail !== '' ? " ({$detail})" : '').PHP_EOL;
    } else {
        $fail++;
        echo "FAIL  {$label}".($detail !== '' ? " ({$detail})" : '').PHP_EOL;
    }
}

/** @return array<int,array<string,mixed>> */
function runParallel(array $jobs): array
{
    $procs = [];
    $outputs = [];

    foreach ($jobs as $i => $job) {
        $cmd = [PHP_BINARY, __DIR__.'/parallel_worker.php', $job['mode'], json_encode($job['payload'])];
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $env = array_merge(getenv(), ['DB_DATABASE' => getenv('DB_DATABASE') ?: 'pinjaminperpus_staging']);

        $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__), $env);
        if (! is_resource($proc)) {
            $outputs[$i] = ['error' => 'spawn_failed'];

            continue;
        }
        $procs[$i] = ['proc' => $proc, 'pipes' => $pipes];
    }

    foreach ($procs as $i => $handle) {
        $stdout = stream_get_contents($handle['pipes'][1]);
        $stderr = stream_get_contents($handle['pipes'][2]);
        fclose($handle['pipes'][1]);
        fclose($handle['pipes'][2]);
        proc_close($handle['proc']);

        $decoded = json_decode(trim($stdout), true);
        $outputs[$i] = is_array($decoded) ? $decoded : ['ok' => false, 'raw' => trim($stdout), 'stderr' => trim($stderr)];
    }

    return $outputs;
}

// ---------- Fixtures ----------
$actor = User::query()->orderBy('id')->firstOrFail();
if (! Admin::where('user_id', $actor->id)->exists()) {
    Admin::create(['user_id' => $actor->id]);
}

$category = Category::firstOrCreate(['name' => 'Parallel Probe']);

$book = Book::create([
    'title' => 'Probe Paralel '.$run,
    'author' => 'Tim QA',
    'publisher' => 'Internal',
    'publish_year' => 2026,
    'isbn' => 'PROBE-'.$run,
    'category_id' => $category->id,
    'stock' => 0,
]);

$registration = $app->make(CopyRegistrationService::class);

$memberA = Member::create([
    'member_id' => 'PA-'.random_int(10000, 99999),
    'account_type' => 'member',
    'name' => 'Anggota Paralel A',
    'email' => strtolower($run).'-a@example.test',
    'password' => Hash::make('password123'),
    'status' => 'active',
    'type' => 'Mahasiswa',
    'fines' => 0,
]);
$memberB = Member::create([
    'member_id' => 'PB-'.random_int(10000, 99999),
    'account_type' => 'member',
    'name' => 'Anggota Paralel B',
    'email' => strtolower($run).'-b@example.test',
    'password' => Hash::make('password123'),
    'status' => 'active',
    'type' => 'Mahasiswa',
    'fines' => 0,
]);

$first = $registration->register($book->id, [
    'quantity' => 1,
    'created_by' => $actor->id,
    'actor_role' => $actor->role,
]);
$copy = $first['copies'][0];
$copy->forceFill(['circulation_status' => 'available', 'label_status' => 'applied'])->save();

echo 'Fixture: book='.$book->id.' copy='.$copy->copy_code.' members='.$memberA->id.','.$memberB->id.PHP_EOL;

// ---------- 1. Dua checkout paralel unit yang sama ----------
$results = runParallel([
    ['mode' => 'checkout', 'payload' => ['member_id' => $memberA->id, 'actor_id' => $actor->id, 'book_id' => $book->id, 'copy_code' => $copy->copy_code]],
    ['mode' => 'checkout', 'payload' => ['member_id' => $memberB->id, 'actor_id' => $actor->id, 'book_id' => $book->id, 'copy_code' => $copy->copy_code]],
]);

$successes = count(array_filter($results, fn ($r) => ($r['ok'] ?? false) === true));
if ($successes === 0) {
    echo 'DEBUG checkout: '.json_encode($results).PHP_EOL;
}
check('dua checkout paralel unit sama → tepat 1 sukses', $successes === 1, 'sukses='.$successes);
check('unit tercatat on_loan satu kali', BookCopy::find($copy->id)->circulation_status === 'on_loan');
check('hanya satu baris borrowings untuk unit', Borrowing::where('book_copy_id', $copy->id)->count() === 1);

// ---------- 2. Dua check-in paralel untuk borrowing yang sama ----------
$borrowing = Borrowing::where('book_copy_id', $copy->id)->first();

if ($borrowing === null) {
    check('ada transaksi untuk check-in paralel', false, 'tidak ada borrowing dibuat');
} else {
$results = runParallel([
    ['mode' => 'return', 'payload' => ['borrowing_id' => $borrowing->id, 'actor_id' => $actor->id]],
    ['mode' => 'return', 'payload' => ['borrowing_id' => $borrowing->id, 'actor_id' => $actor->id]],
]);

$successes = count(array_filter($results, fn ($r) => ($r['ok'] ?? false) === true));
check('dua check-in paralel transaksi sama → tepat 1 sukses', $successes === 1, 'sukses='.$successes);
check('unit kembali available', BookCopy::find($copy->id)->circulation_status === 'available');
check('status transaksi returned', $borrowing->fresh()->status === 'returned');
}

// ---------- 3. Dua registrasi paralel ----------
$results = runParallel([
    ['mode' => 'register', 'payload' => ['book_id' => $book->id, 'actor_id' => $actor->id, 'quantity' => 3]],
    ['mode' => 'register', 'payload' => ['book_id' => $book->id, 'actor_id' => $actor->id, 'quantity' => 3]],
]);

$successes = count(array_filter($results, fn ($r) => ($r['ok'] ?? false) === true));
$codes = BookCopy::where('book_id', $book->id)->pluck('copy_code');

check('dua registrasi paralel 3+3 sukses', $successes === 2, 'sukses='.$successes);
check('total salinan = 7 (1 awal + 6)', $codes->count() === 7, 'total='.$codes->count());
check('tidak ada copy_code duplikat', $codes->count() === $codes->unique()->count());
check('copy_seq unik per judul', BookCopy::where('book_id', $book->id)->pluck('copy_seq')->unique()->count() === 7);

// ---------- Ringkasan ----------
echo PHP_EOL.'HASIL: '.$pass.' pass, '.$fail.' fail'.PHP_EOL;
echo 'Book uji disimpan sebagai penanda: '.$book->title.' (id='.$book->id.')'.PHP_EOL;

exit($fail === 0 ? 0 : 1);
