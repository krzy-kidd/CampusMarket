<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Verification;
use App\Support\SqlFile;
use App\Support\UserRiskAssessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PublicUserController extends Controller
{
    public function show(Request $request, User $user): JsonResponse
    {
        abort_unless($user->account_status === 'active', 404);
        $currentAcademicYearId = AcademicYear::currentId();
        $isVerified = $user->hasVerifiedEmail()
            && $currentAcademicYearId !== null
            && Verification::query()
                ->where('user_id', $user->id)
                ->where('academic_year_id', $currentAcademicYearId)
                ->where('submission_status', 'approved')
                ->exists();
        $reviews = Review::query()
            ->with('reviewer:id,first_name,last_name')
            ->where('reviewed_user_id', $user->id)
            ->where('moderation_status', 'visible')
            ->latest('created_at')
            ->limit(50)
            ->get();
        $reviewStats = Review::query()
            ->selectRaw('AVG(rating) AS rating_average, COUNT(*) AS rating_count')
            ->where('reviewed_user_id', $user->id)
            ->where('moderation_status', 'visible')
            ->first();
        $trustStats = SqlFile::select('users/public_trust_summary', [
            'sales_user_id' => $user->id,
            'purchases_user_id' => $user->id,
            'cancelled_buyer_user_id' => $user->id,
            'cancelled_seller_user_id' => $user->id,
        ])[0];
        $viewer = $request->user();
        $canReport = $viewer !== null
            && $viewer->account_status === 'active'
            && (int) $viewer->id !== (int) $user->id
            && Transaction::query()
                ->where(fn ($query) => $query
                    ->where('buyer_id', $viewer->id)
                    ->where('seller_id', $user->id)
                    ->orWhere(fn ($otherDirection) => $otherDirection
                        ->where('seller_id', $viewer->id)
                        ->where('buyer_id', $user->id)))
                ->exists();
        $imageDisk = Storage::disk((string) config('campus.listing_image_disk', 'public'));
        $listingsQuery = $user->listings()
            ->select(['id', 'seller_id', 'category_id', 'subcategory_id', 'title', 'price'])
            ->with([
                'category:id,category_name',
                'subcategory:id,subcategory_name',
                'images' => fn ($query) => $query
                    ->select(['id', 'listing_id', 'image_url'])
                    ->orderBy('position'),
            ])
            ->where('listing_status', 'available')
            ->latest('created_at')
            ->limit(50);
        if (! $isVerified) {
            $listingsQuery->whereRaw('1 = 0');
        }
        if ($viewer !== null && (int) $viewer->id !== (int) $user->id) {
            $relationshipBlocked = (bool) SqlFile::select('users/is_blocked_by_viewer_or_target', [
                'viewer_blocker_id' => $viewer->id,
                'target_user_id' => $user->id,
                'target_blocker_id' => $user->id,
                'viewer_blocked_id' => $viewer->id,
            ])[0]->is_blocked;
            if ($relationshipBlocked) {
                $listingsQuery->whereRaw('1 = 0');
            }
        }
        $listings = $listingsQuery->get()
            ->map(fn ($listing): array => [
                'id' => $listing->id,
                'title' => $listing->title,
                'price' => $listing->price,
                'category' => $listing->category->category_name,
                'subcategory' => $listing->subcategory?->subcategory_name,
                'images' => $listing->images->take(1)->map(fn ($image): string => $imageDisk->url($image->image_url))->values(),
            ]);

        return response()->json([
            'seller' => [
                'id' => $user->id,
                'name' => trim($user->first_name.' '.$user->last_name),
                'profile_photo_url' => $user->profilePhotoUrl(),
                'college' => $user->college,
                'course' => $user->course,
                'year_level' => $user->year_level,
                'is_verified' => $isVerified,
                'can_report' => $canReport,
                'rating_average' => $reviewStats?->rating_average === null ? null : round((float) $reviewStats->rating_average, 2),
                'rating_count' => (int) ($reviewStats?->rating_count ?? 0),
                'completed_sales_count' => (int) $trustStats->completed_sales_count,
                'completed_purchases_count' => (int) $trustStats->completed_purchases_count,
                'cancelled_transactions_count' => (int) $trustStats->cancelled_transactions_count,
                'is_repeat_seller' => (int) $trustStats->completed_sales_count >= 2,
                'risk' => UserRiskAssessor::publicSummary($user),
                'listings' => $listings,
                'reviews' => $reviews->map(fn (Review $review): array => [
                    'id' => $review->id,
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'created_at' => $review->created_at,
                    'reviewer' => $review->reviewer ? trim($review->reviewer->first_name.' '.$review->reviewer->last_name) : 'Campus student',
                ]),
            ],
        ]);
    }
}
