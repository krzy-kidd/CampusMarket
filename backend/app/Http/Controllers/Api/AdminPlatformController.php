<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Support\AdminAuditLogger;
use App\Support\SqlFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminPlatformController extends Controller
{
    public function platformSettings(): JsonResponse
    {
        $setting = PlatformSetting::query()
            ->where('setting_key', 'seller_unlock_response_hours')
            ->firstOrFail();

        return response()->json([
            'platform_settings' => [
                'seller_unlock_response_hours' => (int) $setting->setting_value,
                'cancellation_response_hours' => PlatformSetting::cancellationResponseHours(),
            ],
        ]);
    }

    public function campusLocations(): JsonResponse
    {
        return response()->json([
            'campus_locations' => SqlFile::select('transactions/list_campus_locations_for_admin'),
        ]);
    }

    public function storeCampusLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'zone' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $validated['name'] = trim($validated['name']);
        $validated['zone'] = trim($validated['zone']);
        $validated['description'] = isset($validated['description']) ? (trim($validated['description']) ?: null) : null;
        abort_if($validated['name'] === '' || $validated['zone'] === '', 422, 'A location name and campus zone are required.');
        DB::transaction(function () use ($request, $validated): void {
            abort_if(
                SqlFile::select('transactions/find_campus_location_by_name', ['name' => $validated['name']]) !== [],
                409,
                'A campus location with this name already exists.',
            );
            SqlFile::execute('transactions/insert_campus_location', $validated);
            $locationId = (int) SqlFile::select('transactions/last_inserted_campus_location')[0]->id;
            SqlFile::execute('transactions/insert_campus_location_audit', [
                'user_id' => $request->user()->id,
                'action' => 'campus_location_created',
                'location_id' => $locationId,
                'created_at' => now(),
            ]);
        });
        Cache::forget(ListingController::CAMPUS_LOCATIONS_CACHE_KEY);

        return response()->json(['message' => 'Campus meetup location added.'], 201);
    }

    public function updateCampusLocation(Request $request, int $location): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $location, $validated): void {
            abort_unless(
                SqlFile::select('transactions/find_campus_location_by_id', ['location_id' => $location]) !== [],
                404,
                'Campus meetup location not found.',
            );
            SqlFile::execute('transactions/update_campus_location', [
                'location_id' => $location,
                'is_active' => $validated['is_active'],
            ]);
            SqlFile::execute('transactions/insert_campus_location_audit', [
                'user_id' => $request->user()->id,
                'action' => $validated['is_active'] ? 'campus_location_activated' : 'campus_location_deactivated',
                'location_id' => $location,
                'created_at' => now(),
            ]);
        });
        Cache::forget(ListingController::CAMPUS_LOCATIONS_CACHE_KEY);

        return response()->json(['message' => 'Campus meetup location updated.']);
    }

    public function updatePlatformSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'seller_unlock_response_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'cancellation_response_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
        ]);
        $adminId = Admin::query()->where('user_id', $request->user()->id)->value('id');

        $cancellationSetting = null;
        $setting = DB::transaction(function () use ($validated, $adminId, &$cancellationSetting): PlatformSetting {
            $setting = PlatformSetting::query()
                ->where('setting_key', 'seller_unlock_response_hours')
                ->lockForUpdate()
                ->firstOrFail();
            $setting->update([
                'setting_value' => (string) $validated['seller_unlock_response_hours'],
                'updated_by' => $adminId,
            ]);

            if (array_key_exists('cancellation_response_hours', $validated)) {
                $cancellationSetting = PlatformSetting::query()->updateOrCreate(
                    ['setting_key' => 'cancellation_response_hours'],
                    [
                        'setting_value' => (string) $validated['cancellation_response_hours'],
                        'updated_by' => $adminId,
                    ],
                );
            }

            return $setting->fresh();
        });
        AdminAuditLogger::record($request, 'seller_unlock_response_window_updated', 'platform_setting', $setting->id);
        if ($cancellationSetting !== null) {
            AdminAuditLogger::record($request, 'cancellation_response_window_updated', 'platform_setting', $cancellationSetting->id);
        }

        return response()->json([
            'platform_settings' => [
                'seller_unlock_response_hours' => (int) $setting->setting_value,
                'cancellation_response_hours' => PlatformSetting::cancellationResponseHours(),
            ],
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        return response()->json(
            AuditLog::query()
                ->with('admin.user:id,first_name,last_name,email')
                ->when($request->filled('action'), fn (Builder $query) => $query->where('action', 'like', '%'.trim((string) $request->query('action')).'%'))
                ->orderByDesc('created_at')
                ->paginate(50),
        );
    }
}
