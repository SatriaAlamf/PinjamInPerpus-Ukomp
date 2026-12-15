<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurgeCopyEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function putFile(string $path, int $daysOld): void
    {
        Storage::disk('public')->put($path, 'dummy');
        $full = Storage::disk('public')->path($path);
        touch($full, now()->subDays($daysOld)->getTimestamp());
    }

    public function test_old_files_are_deleted_and_new_files_kept(): void
    {
        $this->putFile('evidence/copies/2022/01/lama.jpg', 1200);
        $this->putFile('evidence/copies/2022/02/lama2.png', 1100);
        $this->putFile('evidence/copies/2026/01/baru.jpg', 10);

        $this->artisan('copies:purge-evidence')->assertExitCode(0);

        Storage::disk('public')->assertMissing('evidence/copies/2022/01/lama.jpg');
        Storage::disk('public')->assertMissing('evidence/copies/2022/02/lama2.png');
        Storage::disk('public')->assertExists('evidence/copies/2026/01/baru.jpg');
    }

    public function test_dry_run_keeps_everything(): void
    {
        $this->putFile('evidence/copies/2022/01/lama.jpg', 1200);

        $this->artisan('copies:purge-evidence', ['--dry-run' => true])->assertExitCode(0);

        Storage::disk('public')->assertExists('evidence/copies/2022/01/lama.jpg');
    }

    public function test_custom_retention_days_and_limit_are_respected(): void
    {
        $this->putFile('evidence/copies/2026/01/a.jpg', 40);
        $this->putFile('evidence/copies/2026/01/b.jpg', 35);
        $this->putFile('evidence/copies/2026/01/c.jpg', 5);

        $this->artisan('copies:purge-evidence', ['--days' => 30, '--limit' => 1])->assertExitCode(0);

        $total = count(Storage::disk('public')->allFiles('evidence/copies'));
        $this->assertSame(2, $total);
    }

    public function test_missing_folder_is_handled(): void
    {
        $this->artisan('copies:purge-evidence')->assertExitCode(0);
    }
}
