<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Review;
use App\Support\AdminAuditLogger;
use App\Support\SqlFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminReviewController extends Controller
{
    public function reviews(): JsonResponse
    {
        return response()->json(
            Review::query()
                ->with(['reviewer:id,first_name,last_name', 'reviewedUser:id,first_name,last_name', 'transaction:id,transaction_status'])
                ->withCount('moderationHistory')
                ->orderByDesc('created_at')
                ->paginate(30),
        );
    }

    public function moderateReview(Request $request, Review $review): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['hidden', 'removed', 'restored'])],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $adminId = Admin::query()->where('user_id', $request->user()->id)->firstOrFail()->id;

        $review = DB::transaction(function () use ($request, $review, $validated, $adminId): Review {
            $review = Review::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            abort_if($validated['action'] === 'restored' && $review->moderation_status === 'visible', 409, 'This review is already public.');
            abort_if($validated['action'] === $review->moderation_status, 409, 'This review already has that moderation status.');
            abort_if($validated['action'] !== 'restored' && $review->moderation_status === 'removed', 409, 'A removed review cannot be moderated again.');

            $review->forceFill([
                'moderation_status' => $validated['action'] === 'restored' ? 'visible' : $validated['action'],
                'moderated_by' => $adminId,
                'moderation_reason' => $validated['reason'],
                'moderated_at' => now(),
            ])->save();
            DB::table('review_moderation_history')->insert([
                'review_id' => $review->id,
                'admin_id' => $adminId,
                'action' => $validated['action'],
                'reason' => $validated['reason'],
                'created_at' => now(),
            ]);
            $notificationMessage = match ($validated['action']) {
                'hidden' => 'Your review is hidden from public profiles. Reason: '.$validated['reason'],
                'removed' => 'Your review was removed from public profiles. Reason: '.$validated['reason'],
                'restored' => 'Your review is visible on public profiles again. Note: '.$validated['reason'],
            };
            SqlFile::execute('notifications/insert', [
                'user_id' => $review->reviewer_id,
                'notification_type' => 'review_moderation',
                'message' => $notificationMessage,
                'action_url' => '/transactions/'.$review->transaction_id,
                'created_at' => now(),
            ]);
            AdminAuditLogger::record($request, 'review_'.$validated['action'], 'review', $review->id);

            return $review->fresh(['moderator']);
        });

        return response()->json(['review' => $review]);
    }

    public function reviewModerationHistory(Review $review): JsonResponse
    {
        return response()->json([
            'history' => DB::table('review_moderation_history')
                ->join('admins', 'admins.id', '=', 'review_moderation_history.admin_id')
                ->join('users', 'users.id', '=', 'admins.user_id')
                ->where('review_moderation_history.review_id', $review->id)
                ->orderByDesc('review_moderation_history.created_at')
                ->get([
                    'review_moderation_history.action',
                    'review_moderation_history.reason',
                    'review_moderation_history.created_at',
                    'users.first_name as admin_first_name',
                    'users.last_name as admin_last_name',
                ]),
        ]);
    }
}
