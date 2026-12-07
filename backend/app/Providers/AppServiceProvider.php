<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\DevCommands;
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
    }
}
