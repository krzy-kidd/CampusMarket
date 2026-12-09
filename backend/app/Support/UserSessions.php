<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UserSessions
{
    /**
     * Other stored sessions for the user that are still actively in use.
     *
     * @return Collection<int, object>
     */
    public static function activeOthers(User $user, ?string $currentSessionId): Collection
    {
        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($currentSessionId !== null, fn ($query) => $query->where('id', '!=', $currentSessionId))
            ->where('last_activity', '>=', now()->subMinutes((int) config('campus.single_device_activity_minutes'))->timestamp)
            ->orderByDesc('last_activity')
            ->get();
    }

    /**
     * End every stored session for the user except the current one and invalidate remember-me cookies.
     */
    public static function endOthers(User $user, ?string $currentSessionId): int
    {
        $query = DB::table('sessions')->where('user_id', $user->id);

        if ($currentSessionId !== null) {
            $query->where('id', '!=', $currentSessionId);
        }

        $ended = $query->delete();

        if ($ended > 0) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        }

        return $ended;
    }

    /**
     * End every stored session for the user and always invalidate remember-me cookies.
     *
     * Used when an account is deactivated or deleted: a remember-me cookie could
     * otherwise restore a signed-in session even after the session rows are gone.
     */
    public static function endAll(User $user): int
    {
        $ended = DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        return $ended;
    }
}
