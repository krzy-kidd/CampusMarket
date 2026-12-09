<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
        $lifetime = (int) config('session.lifetime');

        $sessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes($lifetime)->timestamp)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'id' => $session->id,
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'last_active_at' => Carbon::createFromTimestamp($session->last_activity)->toIso8601String(),
                'is_current' => $session->id === $currentSessionId,
            ]);

        return response()->json([
            'sessions' => $sessions,
            'sessions_are_stored' => config('session.driver') === 'database',
            'single_device_session' => (bool) $user->single_device_session,
        ]);
    }

    public function heartbeat(): JsonResponse
    {
        return response()->json(['message' => 'Session heartbeat recorded.']);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'single_device_session' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $enabled = (bool) $validated['single_device_session'];

        if ($enabled && config('session.driver') !== 'database') {
            return response()->json([
                'message' => 'Only-one-device sign-in requires database-backed sessions.',
            ], 422);
        }

        $user->forceFill(['single_device_session' => $enabled])->save();

        $ended = $enabled
            ? UserSessions::endOthers($user, $request->hasSession() ? $request->session()->getId() : null)
            : 0;

        return response()->json([
            'message' => match (true) {
                ! $enabled => 'You can now stay signed in on multiple devices.',
                $ended > 0 => 'Only one active device is allowed. Your other devices were signed out.',
                default => 'Only one active device is allowed.',
            },
            'single_device_session' => (bool) $user->single_device_session,
        ]);
    }

    public function destroy(Request $request, string $session): JsonResponse
    {
        $user = $request->user();

        abort_if(
            $request->hasSession() && $request->session()->getId() === $session,
            422,
            'Use Sign out to end this session.',
        );

        $deleted = DB::table('sessions')
            ->where('id', $session)
            ->where('user_id', $user->id)
            ->delete();

        abort_if($deleted === 0, 404, 'That session was not found.');

        // A remember-me cookie could restore a revoked session, so rotate the token.
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        return response()->json(['message' => 'That device has been signed out.']);
    }
}
