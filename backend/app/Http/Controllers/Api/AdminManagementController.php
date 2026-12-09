<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\User;
use App\Support\AdminAuditLogger;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function admins(): JsonResponse
    {
        return response()->json([
            'admins' => Admin::query()->with('user:id,first_name,last_name,email,account_status')
                ->orderBy('role')
                ->orderBy('id')
                ->get(['id', 'user_id', 'role', 'account_status', 'created_at']),
        ]);
    }

    public function storeAdmin(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'first_name' => is_string($request->input('first_name')) ? trim($request->input('first_name')) : $request->input('first_name'),
            'last_name' => is_string($request->input('last_name')) ? trim($request->input('last_name')) : $request->input('last_name'),
        ]);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'ends_with:@'.config('campus.wmsu_email_domain'), 'unique:users,email'],
            'password' => ['required', 'confirmed', 'regex:/\A(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]{8,}\z/'],
        ]);

        $admin = DB::transaction(function () use ($validated): Admin {
            $user = User::query()->create([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'account_status' => 'active',
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return Admin::query()->create([
                'user_id' => $user->id,
                'role' => 'verification_admin',
                'account_status' => 'active',
            ]);
        });

        AdminAuditLogger::record($request, 'admin_created', 'admin', $admin->id);

        return response()->json([
            'admin' => $admin->load('user:id,first_name,last_name,email,account_status'),
        ], 201);
    }

    public function updateAdmin(Request $request, Admin $admin): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(['verification_admin', 'super_admin'])],
            'account_status' => ['sometimes', 'required', Rule::in(['active', 'deactivated'])],
        ]);
        $actorAdmin = Admin::query()->where('user_id', $request->user()->id)->firstOrFail();
        $changingSelfSuperAdmin = $admin->id === $actorAdmin->id
            && $admin->isActiveSuperAdmin()
            && (($validated['account_status'] ?? 'active') !== 'active' || ($validated['role'] ?? 'super_admin') !== 'super_admin');
        abort_if($changingSelfSuperAdmin, 409, 'Use another active Super Admin account to change your own role or status.');

        $transferSuperAdmin = ($validated['role'] ?? $admin->role) === 'super_admin'
            && ($validated['account_status'] ?? $admin->account_status) === 'active'
            && $admin->id !== $actorAdmin->id
            && $actorAdmin->isActiveSuperAdmin();
        abort_if(
            $transferSuperAdmin
                && (($validated['account_status'] ?? $admin->account_status) !== 'active'
                    || $admin->user->account_status !== 'active'),
            409,
            'Super Admin access can only be transferred to an active administrator account.',
        );
        $lastActiveSuperAdmin = $admin->isActiveSuperAdmin()
            && (($validated['account_status'] ?? 'active') !== 'active' || ($validated['role'] ?? 'super_admin') !== 'super_admin')
            && Admin::query()->where('role', 'super_admin')->where('account_status', 'active')->count() <= 1;
        abort_if($lastActiveSuperAdmin && ! $transferSuperAdmin, 409, 'The last active Super Admin cannot be deactivated or demoted.');

        DB::transaction(function () use ($admin, $actorAdmin, $validated, $transferSuperAdmin): void {
            if ($transferSuperAdmin) {
                $actorAdmin->update(['role' => 'verification_admin']);
            }

            $admin->update($validated);

            if (($validated['account_status'] ?? null) === 'deactivated') {
                $adminUser = $admin->user;
                if ($adminUser !== null) {
                    UserSessions::endAll($adminUser);
                    $adminUser->tokens()->delete();
                }
            }
        });

        AdminAuditLogger::record($request, 'admin_updated', 'admin', $admin->id);
        if ($transferSuperAdmin) {
            AdminAuditLogger::record($request, 'super_admin_role_transferred', 'admin', $admin->id);
        }

        return response()->json([
            'admin' => $admin->fresh()->load('user:id,first_name,last_name,email,account_status'),
        ]);
    }
}
