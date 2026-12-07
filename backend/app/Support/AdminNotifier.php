<?php

namespace App\Support;

use App\Models\Admin;
use App\Notifications\AdminAlertEmail;
use Throwable;

final class AdminNotifier
{
    public static function send(string $summary): void
    {
        Admin::query()
            ->with('user')
            ->where('account_status', 'active')
            ->whereHas('user', fn ($query) => $query->where('account_status', 'active'))
            ->get()
            ->each(function (Admin $admin) use ($summary): void {
                try {
                    $admin->user?->notify(new AdminAlertEmail($summary));
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
    }
}
