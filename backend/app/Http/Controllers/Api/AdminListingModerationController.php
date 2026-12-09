<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Listing;
use App\Models\Report;
use App\Support\AdminAuditLogger;
use App\Support\SqlFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminListingModerationController extends Controller
{
    public function listings(): JsonResponse
    {
        return response()->json(
            Listing::query()
                ->with([
                    'category:id,category_name',
                    'subcategory:id,category_id,subcategory_name',
                    'seller:id,first_name,last_name,email',
                    'images' => fn ($query) => $query->orderBy('position')->orderBy('id'),
                ])
                ->withCount('transactions')
                ->orderByDesc('created_at')
                ->paginate(30),
        );
    }

    public function archiveListing(Request $request, Listing $listing): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $adminId = Admin::query()->where('user_id', $request->user()->id)->value('id');

        DB::transaction(function () use ($request, $listing, $validated, $adminId): void {
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_if(
                in_array($listing->listing_status, ['pending_agreement', 'locked'], true)
                    || $listing->transactions()->whereIn('transaction_status', ['pending_agreement', 'meetup_arranged', 'disputed'])->exists(),
                409,
                'A listing with an active transaction cannot be archived.',
            );
            abort_if($listing->listing_status === 'sold', 409, 'A sold listing cannot be archived.');
            abort_if($listing->admin_moderated_at !== null, 409, 'This listing is already archived by moderation.');

            SqlFile::execute('listings/admin_archive', [
                'listing_id' => $listing->id,
                'reason' => $validated['reason'],
                'moderated_at' => now(),
                'admin_id' => $adminId,
            ]);
            SqlFile::execute('listings/insert_moderation_history', [
                'listing_id' => $listing->id,
                'admin_id' => $adminId,
                'action' => 'archived',
                'reason' => $validated['reason'],
                'created_at' => now(),
            ]);
            SqlFile::execute('notifications/insert', [
                'user_id' => $listing->seller_id,
                'notification_type' => 'listing_moderation',
                'message' => 'Your listing "'.$listing->title.'" was archived by moderation. Reason: '.$validated['reason'],
                'action_url' => '/my-listings',
                'created_at' => now(),
            ]);
            AdminAuditLogger::record($request, 'listing_archived', 'listing', $listing->id);
        });
        Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json([
            'message' => 'The listing has been archived.',
            'listing_status' => 'archived',
        ]);
    }

    public function restoreListing(Request $request, Listing $listing): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $adminId = Admin::query()->where('user_id', $request->user()->id)->value('id');

        DB::transaction(function () use ($request, $listing, $validated, $adminId): void {
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $listing->listing_status === 'archived' && ($listing->admin_moderated_at !== null || $listing->admin_report_review_hidden_at !== null),
                409,
                'Only a listing archived by moderation can be restored here.',
            );
            $hasOpenListingReports = Report::query()
                ->where('listing_id', $listing->id)
                ->whereNull('transaction_id')
                ->whereIn('report_status', ['pending', 'in_review'])
                ->exists();
            abort_if($hasOpenListingReports, 409, 'This listing is hidden while an unresolved report is being reviewed.');
            abort_if(
                $listing->admin_content_deletion_started_at !== null || $listing->admin_content_deleted_at !== null,
                409,
                'This listing photos were deleted by moderation and it cannot be restored.',
            );
            abort_unless($listing->quantity_available > 0, 409, 'A listing with no available quantity cannot be restored.');
            abort_unless($listing->seller->isVerifiedForCurrentAcademicYear(), 409, 'The seller must have current student verification before this listing can be restored.');

            SqlFile::execute('listings/admin_restore', [
                'listing_id' => $listing->id,
            ]);
            SqlFile::execute('listings/insert_moderation_history', [
                'listing_id' => $listing->id,
                'admin_id' => $adminId,
                'action' => 'restored',
                'reason' => $validated['reason'],
                'created_at' => now(),
            ]);
            SqlFile::execute('notifications/insert', [
                'user_id' => $listing->seller_id,
                'notification_type' => 'listing_moderation',
                'message' => 'Your listing "'.$listing->title.'" was restored by moderation. Note: '.$validated['reason'],
                'action_url' => '/my-listings',
                'created_at' => now(),
            ]);
            AdminAuditLogger::record($request, 'listing_restored', 'listing', $listing->id);
        });
        Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json([
            'message' => 'The listing has been restored.',
            'listing_status' => 'available',
        ]);
    }
}
