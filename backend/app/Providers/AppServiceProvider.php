<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        if (PHP_OS_FAMILY === 'Windows' && $this->app->runningInConsole()) {
            DevCommands::register(
                'powershell -NoProfile -ExecutionPolicy Bypass -File '.escapeshellarg(base_path('serve.ps1')),
                'server',
            );
        }

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $frontendUrl = explode(',', (string) config('campus.frontend_url'))[0];

            return rtrim(trim($frontendUrl), '/').'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->email,
            ]);
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));

            return Limit::perMinute(6)->by($email.'|'.$request->ip());
        });

        // Aggregates across source IPs so rotating IPs cannot bypass the
        // per-email+IP limit above; generous enough for legitimate sign-ins
        // from several devices.
        RateLimiter::for('login-account', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));

            return Limit::perMinute(20)->by($email);
        });
    }
}
