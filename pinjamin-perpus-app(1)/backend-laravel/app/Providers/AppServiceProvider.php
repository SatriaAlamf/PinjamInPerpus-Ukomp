<?php

namespace App\Providers;

use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Observers\BookCopyObserver;
use App\Observers\BorrowingObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Borrowing::observe(BorrowingObserver::class);
        BookCopy::observe(BookCopyObserver::class);

        // Granular Rate Limiters for Authentication
        RateLimiter::for('auth-login', function (Request $request) {
            $email = (string) $request->email;

            return Limit::perMinute(5)->by($request->ip().'|'.strtolower(trim($email)));
        });

        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('auth-otp', function (Request $request) {
            $email = (string) $request->email;

            return Limit::perMinute(5)->by($request->ip().'|'.strtolower(trim($email)));
        });

        // Social Reading (Phase 1)
        RateLimiter::for('social-follow', function (Request $request) {
            $key = $this->socialKey($request);

            return [
                Limit::perMinute(5)->by($key),
                Limit::perHour(30)->by($key),
            ];
        });

        RateLimiter::for('social-read', function (Request $request) {
            return Limit::perMinute(120)->by($this->socialKey($request));
        });
    }

    private function socialKey(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        return $userId ? 'user:'.$userId : 'ip:'.$request->ip();
    }
}
