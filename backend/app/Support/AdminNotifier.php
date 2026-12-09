<?php

namespace App\Support;

use App\Models\Admin;
use App\Notifications\AdminAlertEmail;
use Throwable;

final class AdminNotifier
{
    public static function send(string $summary, string $preferenceKey): void
    {
        if (app()->runningUnitTests()) {
            self::dispatchAlerts($summary, $preferenceKey);

            return;
        }

        defer(fn () => self::dispatchAlerts($summary, $preferenceKey));
    }

    private static function dispatchAlerts(string $summary, string $preferenceKey): void
    {
        Admin::query()
            ->with('user')
            ->where('account_status', 'active')
            ->whereHas('user', fn ($query) => $query->where('account_status', 'active'))
            ->get()
            ->each(function (Admin $admin) use ($summary, $preferenceKey): void {
                $user = $admin->user;

                if ($user === null || ! $user->wantsNotification($preferenceKey)) {
                    return;
                }

                try {
                    $user->notify(new AdminAlertEmail($summary));
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
    }
}
