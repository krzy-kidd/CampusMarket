<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\AuditLog;
use Illuminate\Http\Request;

final class AdminAuditLogger
{
    public static function record(Request $request, string $action, string $targetType, ?int $targetId): void
    {
        $adminId = Admin::query()->where('user_id', $request->user()->id)->value('id');

        AuditLog::query()->create([
            'admin_id' => $adminId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'created_at' => now(),
        ]);
    }
}
