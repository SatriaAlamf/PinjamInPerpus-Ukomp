<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TestApiCommand extends Command
{
    protected $signature = 'api:test {--section=all : Jalankan test specific section (all|auth|public|staff|mobile)}';
    protected $description = 'Test API endpoints untuk PinjamIn Perpus';

    protected $baseUrl;
    protected $staffToken = null;
    protected $memberToken = null;
    protected $passed = 0;
    protected $failed = 0;

    public function __construct()
    {
        parent::__construct();
        $this->baseUrl = 'http://127.0.0.1:8000/api';
    }

    public function handle()
    {
        $section = $this->option('section');
        
        $this->info("\n╔════════════════════════════════════════════════════════════╗");
        $this->info("║         PinjamIn Perpus - API Test Suite                   ║");
        $this->info("╚════════════════════════════════════════════════════════════╝\n");

        try {
            // Health Check
            $this->testSection('HEALTH CHECK', function() {
                $this->testEndpoint('GET', '/health', [], null, 'Health Check');
            });

            if ($section === 'all' || $section === 'public') {
                $this->testPublicEndpoints();
            }

            if ($section === 'all' || $section === 'auth') {
                $this->testAuthentication();
            }

            if ($section === 'all' || $section === 'staff') {
                $this->testStaffEndpoints();
            }

            if ($section === 'all' || $section === 'mobile') {
                $this->testMobileEndpoints();
            }

            // Summary
            $this->newLine();
            $this->info("╔════════════════════════════════════════════════════════════╗");
            $this->info("║                    TEST SUMMARY                            ║");
            $this->info("╠════════════════════════════════════════════════════════════╣");
            $this->info("║  ✓ Passed: {$this->passed}                                           ║");
            $this->info("║  ✗ Failed: {$this->failed}                                           ║");
            $this->info("╚════════════════════════════════════════════════════════════╝\n");

            return $this->failed > 0 ? 1 : 0;

        } catch (\Exception $e) {
            $this->error("Connection Error: " . $e->getMessage());
            $this->info("Pastikan Laravel server sudah berjalan: php artisan serve");
            return 1;
        }
    }

    protected function testSection($title, $callback)
    {
        $this->newLine();
        $this->info("━━━━━ {$title} ━━━━━");
        $callback();
    }

    protected function testEndpoint($method, $endpoint, $body = [], $token = null, $description = '')
    {
        try {
            $request = Http::withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ]);

            if ($token) {
                $request = $request->withToken($token);
            }

            $url = $this->baseUrl . $endpoint;

            if ($method === 'GET') {
                $response = $request->get($url);
            } elseif ($method === 'POST') {
                $response = $request->post($url, $body);
            } elseif ($method === 'PUT') {
                $response = $request->put($url, $body);
            } elseif ($method === 'DELETE') {
                $response = $request->delete($url);
            }

            if ($response->successful()) {
                $this->line("  <fg=green>✓</> {$description}");
                $this->passed++;
                return $response->json();
            } else {
                $this->line("  <fg=red>✗</> {$description} (HTTP {$response->status()})");
                $this->failed++;
                return null;
            }
        } catch (\Exception $e) {
            $this->line("  <fg=red>✗</> {$description} (Error: {$e->getMessage()})");
            $this->failed++;
            return null;
        }
    }

    protected function testPublicEndpoints()
    {
        $this->testSection('PUBLIC ENDPOINTS', function() {
            $this->testEndpoint('GET', '/categories', [], null, 'Get Categories');
            $this->testEndpoint('GET', '/books', [], null, 'Get Books');
            $this->testEndpoint('GET', '/books/popular', [], null, 'Get Popular Books');
            $this->testEndpoint('GET', '/books/new-arrivals', [], null, 'Get New Arrivals');
            $this->testEndpoint('GET', '/library-info', [], null, 'Get Library Info');
            $this->testEndpoint('GET', '/borrowing-rules', [], null, 'Get Borrowing Rules');
            $this->testEndpoint('GET', '/banners/active', [], null, 'Get Active Banners');
        });
    }

    protected function testAuthentication()
    {
        $this->testSection('STAFF AUTHENTICATION', function() {
            // Login
            $response = $this->testEndpoint('POST', '/staff/login', [
                'email' => 'admin@perpus.com',
                'password' => 'password123'
            ], null, 'Staff Login');

            if ($response && isset($response['data']['token'])) {
                $this->staffToken = $response['data']['token'];
                $this->line("    <fg=cyan>→</> Token received");
            }

            // Profile
            if ($this->staffToken) {
                $this->testEndpoint('GET', '/staff/profile', [], $this->staffToken, 'Staff Profile');
            }
        });

        $this->testSection('MEMBER AUTHENTICATION', function() {
            // Login
            $response = $this->testEndpoint('POST', '/member/login', [
                'email' => 'mahasiswa@test.com',
                'password' => 'password123'
            ], null, 'Member Login');

            if ($response && isset($response['data']['token'])) {
                $this->memberToken = $response['data']['token'];
                $this->line("    <fg=cyan>→</> Token received");
            }

            // Profile
            if ($this->memberToken) {
                $this->testEndpoint('GET', '/member/profile', [], $this->memberToken, 'Member Profile');
            }
        });
    }

    protected function testStaffEndpoints()
    {
        if (!$this->staffToken) {
            // Login first
            $response = Http::post($this->baseUrl . '/staff/login', [
                'email' => 'admin@perpus.com',
                'password' => 'password123'
            ]);
            if ($response->successful()) {
                $this->staffToken = $response->json()['data']['token'];
            }
        }

        $this->testSection('DASHBOARD', function() {
            $this->testEndpoint('GET', '/dashboard', [], $this->staffToken, 'Dashboard Stats');
            $this->testEndpoint('GET', '/dashboard/borrowing-chart', [], $this->staffToken, 'Borrowing Chart');
            $this->testEndpoint('GET', '/dashboard/popular-books', [], $this->staffToken, 'Popular Books');
            $this->testEndpoint('GET', '/dashboard/active-members', [], $this->staffToken, 'Active Members');
        });

        $this->testSection('MEMBERS MANAGEMENT', function() {
            $this->testEndpoint('GET', '/members', [], $this->staffToken, 'Get All Members');
            $this->testEndpoint('GET', '/members/pending', [], $this->staffToken, 'Get Pending Members');
            $this->testEndpoint('GET', '/members/1', [], $this->staffToken, 'Get Member Detail');
        });

        $this->testSection('BORROWINGS MANAGEMENT', function() {
            $this->testEndpoint('GET', '/borrowings', [], $this->staffToken, 'Get All Borrowings');
            $this->testEndpoint('GET', '/borrowings/active', [], $this->staffToken, 'Get Active Borrowings');
            $this->testEndpoint('GET', '/borrowings/overdue', [], $this->staffToken, 'Get Overdue Borrowings');
        });

        $this->testSection('EXTENSIONS MANAGEMENT', function() {
            $this->testEndpoint('GET', '/extensions', [], $this->staffToken, 'Get All Extensions');
            $this->testEndpoint('GET', '/extensions/pending', [], $this->staffToken, 'Get Pending Extensions');
        });

        $this->testSection('REVIEWS MANAGEMENT', function() {
            $this->testEndpoint('GET', '/reviews', [], $this->staffToken, 'Get All Reviews');
            $this->testEndpoint('GET', '/reviews/reported', [], $this->staffToken, 'Get Reported Reviews');
        });

        $this->testSection('REPORTS', function() {
            $this->testEndpoint('GET', '/reports/borrowings', [], $this->staffToken, 'Borrowings Report');
            $this->testEndpoint('GET', '/reports/members', [], $this->staffToken, 'Members Report');
            $this->testEndpoint('GET', '/reports/books', [], $this->staffToken, 'Books Report');
            $this->testEndpoint('GET', '/reports/fines', [], $this->staffToken, 'Fines Report');
        });

        $this->testSection('SETTINGS MANAGEMENT', function() {
            $this->testEndpoint('GET', '/settings', [], $this->staffToken, 'Get All Settings');
        });

        $this->testSection('BANNERS MANAGEMENT', function() {
            $this->testEndpoint('GET', '/banners', [], $this->staffToken, 'Get All Banners');
        });

        $this->testSection('CRUD TEST - CATEGORY', function() {
            // Create
            $response = $this->testEndpoint('POST', '/categories', [
                'name' => 'Test Category CLI',
                'description' => 'Created via CLI test'
            ], $this->staffToken, 'Create Category');

            if ($response && isset($response['data']['id'])) {
                $id = $response['data']['id'];
                
                // Update
                $this->testEndpoint('PUT', "/categories/{$id}", [
                    'name' => 'Test Category CLI (Updated)',
                    'description' => 'Updated via CLI test'
                ], $this->staffToken, 'Update Category');

                // Delete
                $this->testEndpoint('DELETE', "/categories/{$id}", [], $this->staffToken, 'Delete Category');
            }
        });
    }

    protected function testMobileEndpoints()
    {
        if (!$this->memberToken) {
            // Login first
            $response = Http::post($this->baseUrl . '/member/login', [
                'email' => 'mahasiswa@test.com',
                'password' => 'password123'
            ]);
            if ($response->successful()) {
                $this->memberToken = $response->json()['data']['token'];
            }
        }

        $this->testSection('MOBILE - PUBLIC', function() {
            $this->testEndpoint('GET', '/mobile/home', [], null, 'Mobile Home');
            $this->testEndpoint('GET', '/mobile/library-info', [], null, 'Mobile Library Info');
            $this->testEndpoint('GET', '/mobile/catalog/categories', [], null, 'Mobile Categories');
            $this->testEndpoint('GET', '/mobile/catalog/popular', [], null, 'Mobile Popular Books');
            $this->testEndpoint('GET', '/mobile/catalog/new-arrivals', [], null, 'Mobile New Arrivals');
            $this->testEndpoint('GET', '/mobile/catalog/search?q=laskar', [], null, 'Mobile Search');
        });

        $this->testSection('MOBILE - AUTHENTICATED', function() {
            $this->testEndpoint('GET', '/mobile/borrowings', [], $this->memberToken, 'My Borrowings');
            $this->testEndpoint('GET', '/mobile/borrowings/active', [], $this->memberToken, 'Active Borrowings');
            $this->testEndpoint('GET', '/mobile/borrowings/history', [], $this->memberToken, 'Borrowing History');
            $this->testEndpoint('GET', '/mobile/borrowings/statistics', [], $this->memberToken, 'Borrowing Statistics');
            $this->testEndpoint('GET', '/mobile/notifications', [], $this->memberToken, 'My Notifications');
            $this->testEndpoint('GET', '/mobile/notifications/unread-count', [], $this->memberToken, 'Unread Count');
        });
    }
}
