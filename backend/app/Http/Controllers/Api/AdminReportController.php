<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Listing;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use App\Support\AdminAuditLogger;
use App\Support\SqlFile;
use App\Support\TransactionActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class AdminReportController extends Controller
{
    public function reports(Request $request): JsonResponse
    {
        return $this->reportQueue($request, false);
    }

    public function disputes(Request $request): JsonResponse
    {
        return $this->reportQueue($request, true);
    }

    private function reportQueue(Request $request, bool $disputes): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['pending', 'in_review', 'resolved', 'dismissed'])],
        ]);
        $query = Report::query()
            ->with([
                'reporter:id,first_name,last_name,email',
                'reportedUser:id,first_name,last_name,email',
                'listing:id,title,seller_id,listing_status,admin_moderated_at,admin_content_deleted_at,admin_content_deletion_started_at,admin_report_review_hidden_at',
                'listing.seller:id,first_name,last_name,email',
                'listing.images:id,listing_id,image_url,position',
                'transaction:id,listing_id,buyer_id,seller_id,transaction_status,agreed_price,payment_method,buyer_payment_method_confirmed_at,seller_payment_method_confirmed_at,buyer_payment_confirmed_at,seller_payment_confirmed_at,buyer_completion_confirmed_at,seller_completion_confirmed_at',
                'transaction.listing:id,title,seller_id,listing_status,admin_moderated_at,admin_content_deleted_at,admin_content_deletion_started_at,admin_report_review_hidden_at',
                'transaction.listing.seller:id,first_name,last_name,email',
                'transaction.listing.images:id,listing_id,image_url,position',
                'transaction.buyer:id,first_name,last_name,email',
                'transaction.seller:id,first_name,last_name,email',
            ]);
        $query->when(
            $disputes,
            fn (Builder $query) => $query->whereNotNull('transaction_id'),
            fn (Builder $query) => $query->whereNull('transaction_id'),
        );

        return response()->json(
            $query
                ->when(isset($filters['status']), fn (Builder $query) => $query->where('report_status', $filters['status']))
                ->orderByDesc('created_at')
                ->paginate(20),
        );
    }

    public function updateReport(Request $request, Report $report): JsonResponse
    {
        $validated = $request->validate([
            'report_status' => ['required', Rule::in(['pending', 'in_review', 'resolved', 'dismissed'])],
            'resolution_notes' => ['nullable', 'required_if:report_status,resolved,dismissed', 'string', 'max:5000'],
            'transaction_resolution' => [
                'nullable',
                Rule::requiredIf(
                    $report->transaction_id !== null
                        && in_array($request->input('report_status'), ['resolved', 'dismissed'], true),
                ),
                Rule::in(['resume', 'cancel']),
            ],
        ]);

        $isFinalStatus = in_array($validated['report_status'], ['resolved', 'dismissed'], true);
        abort_if(
            $report->transaction_id !== null
                && $report->report_status !== $validated['report_status']
                && in_array($report->report_status, ['resolved', 'dismissed'], true),
            409,
            'A finalized transaction dispute cannot be reopened.',
        );
        abort_if(
            $report->transaction_id !== null
                && $validated['report_status'] === 'dismissed'
                && ($validated['transaction_resolution'] ?? null) !== 'resume',
            422,
            'A dismissed dispute must resume the transaction.',
        );

        $report = DB::transaction(function () use ($request, $report, $validated, $isFinalStatus): Report {
            $report = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            $transaction = null;

            if ($report->transaction_id !== null && $isFinalStatus) {
                $transaction = Transaction::query()
                    ->whereKey($report->transaction_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                abort_unless($transaction->transaction_status === 'disputed', 409, 'This transaction is no longer awaiting dispute review.');

                if ($validated['transaction_resolution'] === 'resume') {
                    abort_if(
                        User::query()
                            ->whereIn('id', [$transaction->buyer_id, $transaction->seller_id])
                            ->where('account_status', '<>', 'active')
                            ->exists(),
                        409,
                        'This dispute cannot resume while either participant account is inactive. Cancel the transaction after review instead.',
                    );
                    SqlFile::execute('transactions/resume_dispute', ['transaction_id' => $transaction->id]);
                    SqlFile::execute('transactions/lock_listing', ['listing_id' => $transaction->listing_id]);
                    $transaction->refresh();
                    $eventType = 'dispute_resumed';
                    $eventDescription = 'A RECREO administrator reviewed the dispute and resumed the meetup arrangement.';
                } else {
                    SqlFile::execute('transactions/cancel', [
                        'transaction_id' => $transaction->id,
                        'cancelled_at' => now(),
                        'cancellation_reason' => 'The transaction was cancelled by a RECREO administrator after dispute review: '.$validated['resolution_notes'],
                        'preserve_cancellation_requested_at' => false,
                    ]);
                    SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                    $transaction->refresh();
                    $eventType = 'dispute_cancelled';
                    $eventDescription = 'A RECREO administrator reviewed the dispute and cancelled the transaction, releasing the listing.';
                }

                TransactionEvent::query()->create([
                    'transaction_id' => $transaction->id,
                    'actor_id' => $request->user()->id,
                    'event_type' => $eventType,
                    'event_description' => $eventDescription,
                    'created_at' => now(),
                ]);
            }

            if ($report->listing_id !== null) {
                $reportedListing = Listing::query()->whereKey($report->listing_id)->lockForUpdate()->first();
                abort_if(
                    $reportedListing?->admin_content_deletion_started_at !== null
                        && $validated['report_status'] !== 'resolved',
                    409,
                    'A report cannot be dismissed or reopened after listing photo removal has started.',
                );
            }

            $statusChanged = $report->report_status !== $validated['report_status'];
            $report->update([
                'report_status' => $validated['report_status'],
                'resolution_notes' => $validated['resolution_notes'] ?? null,
                'updated_at' => now(),
            ]);

            if ($statusChanged && $report->transaction_id === null && $report->listing_id !== null) {
                $listing = Listing::query()->whereKey($report->listing_id)->lockForUpdate()->first();

                if (
                    $listing !== null
                    && in_array($validated['report_status'], ['in_review', 'resolved'], true)
                ) {
                    $hasActiveTransaction = $listing->transactions()
                        ->whereIn('transaction_status', ['pending_agreement', 'meetup_arranged', 'disputed'])
                        ->exists();
                    if (
                        $listing->listing_status === 'available'
                        && $listing->admin_moderated_at === null
                        && $listing->admin_content_deleted_at === null
                        && $listing->admin_report_review_hidden_at === null
                        && ! $hasActiveTransaction
                    ) {
                        SqlFile::execute('listings/hide_for_report_review', [
                            'listing_id' => $listing->id,
                            'hidden_at' => now(),
                        ]);
                        AdminAuditLogger::record($request, 'listing_hidden_for_report_review', 'listing', $listing->id);
                    }
                }

                if ($listing !== null && $validated['report_status'] === 'dismissed' && $listing->admin_report_review_hidden_at !== null) {
                    $otherActionableReports = Report::query()
                        ->where('listing_id', $listing->id)
                        ->whereNull('transaction_id')
                        ->where('id', '<>', $report->id)
                        ->whereIn('report_status', ['pending', 'in_review', 'resolved'])
                        ->exists();

                    if (! $otherActionableReports) {
                        SqlFile::execute('listings/restore_after_report_dismissal', [
                            'listing_id' => $listing->id,
                        ]);
                        AdminAuditLogger::record($request, 'listing_restored_after_report_dismissal', 'listing', $listing->id);
                    }
                }
            }

            if ($statusChanged) {
                $transaction ??= $report->transaction_id !== null
                    ? Transaction::query()->find($report->transaction_id)
                    : null;
                $listingSellerId = $report->listing_id !== null
                    ? Listing::query()->whereKey($report->listing_id)->value('seller_id')
                    : null;
                $recipientIds = $transaction !== null
                    ? [$transaction->buyer_id, $transaction->seller_id]
                    : [$report->reporter_id, $report->reported_user_id, $listingSellerId];
                $statusLabel = str_replace('_', ' ', $validated['report_status']);
                $message = $transaction !== null
                    ? 'A RECREO administrator updated the transaction dispute status to '.$statusLabel.'.'
                    : 'A RECREO administrator updated your listing report status to '.$statusLabel.'.';

                foreach (array_unique(array_filter($recipientIds)) as $userId) {
                    $actionUrl = $transaction !== null
                        ? '/transactions/'.$transaction->id
                        : ($report->listing_id !== null
                            ? ((int) $userId === (int) $listingSellerId ? '/my-listings' : '/reports')
                            : '/reports');
                    SqlFile::execute('notifications/insert', [
                        'user_id' => $userId,
                        'notification_type' => $transaction !== null ? 'transaction_update' : 'report_update',
                        'message' => $message,
                        'action_url' => $actionUrl,
                        'created_at' => now(),
                    ]);
                    TransactionActivity::emailParticipantAfterCommit(
                        (int) $userId,
                        'A RECREO admin updated a report or dispute involving your account. Sign in to view the status.',
                    );
                }
            }

            return $report->fresh([
                'reporter:id,first_name,last_name,email',
                'reportedUser:id,first_name,last_name,email',
                'listing:id,title',
                'transaction',
            ]);
        });
        AdminAuditLogger::record($request,
            $report->transaction_id !== null && $isFinalStatus
                ? 'transaction_dispute_resolved'
                : 'report_status_updated',
            'report',
            $report->id,
        );
        Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json(['report' => $report->fresh()]);
    }

    public function deleteReportedListingContent(Request $request, Report $report): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'min:3', 'max:1000'],
        ]);
        $adminId = Admin::query()->where('user_id', $request->user()->id)->value('id');

        $removal = DB::transaction(function () use ($request, $report, $validated, $adminId): array {
            $report = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_unless($report->report_status === 'resolved', 409, 'Resolve the listing report before removing its listing.');
            abort_if($report->transaction_id !== null, 409, 'Listing content can only be removed from a resolved marketplace report.');
            abort_if($report->listing_id === null, 409, 'This report is not linked to a listing.');

            $listing = Listing::query()->whereKey($report->listing_id)->lockForUpdate()->firstOrFail();
            abort_if($listing->admin_content_deleted_at !== null, 409, 'Listing photos have already been deleted by moderation.');
            abort_if($listing->listing_status === 'sold', 409, 'A sold listing content cannot be removed through report moderation.');
            abort_if(
                in_array($listing->listing_status, ['pending_agreement', 'locked'], true)
                    || $listing->transactions()->whereIn('transaction_status', ['pending_agreement', 'meetup_arranged', 'disputed'])->exists(),
                409,
                'Resolve or cancel the active transaction before deleting listing content.',
            );

            $isStartingRemoval = $listing->admin_content_deletion_started_at === null;
            abort_if($isStartingRemoval && ! filled($validated['reason'] ?? null), 422, 'A reason is required when starting listing content removal.');
            $reason = $isStartingRemoval
                ? 'Listing photos deleted by moderation. Listing metadata retained for reports and transaction history. '.$validated['reason']
                : $listing->admin_moderation_reason;
            $now = now();

            if ($isStartingRemoval) {
                SqlFile::execute('listings/admin_remove_content', [
                    'listing_id' => $listing->id,
                    'reason' => $reason,
                    'moderated_at' => $now,
                    'admin_id' => $adminId,
                    'started_at' => $now,
                ]);
                SqlFile::execute('listings/insert_moderation_history', [
                    'listing_id' => $listing->id,
                    'admin_id' => $adminId,
                    'action' => 'archived',
                    'reason' => $reason,
                    'created_at' => $now,
                ]);
                SqlFile::execute('notifications/insert', [
                    'user_id' => $listing->seller_id,
                    'notification_type' => 'listing_moderation',
                    'message' => 'Your listing "'.$listing->title.'" and its photos are being removed by moderation. Reason: '.$validated['reason'],
                    'action_url' => '/my-listings',
                    'created_at' => $now,
                ]);
                AdminAuditLogger::record($request, 'listing_content_removal_started', 'listing', $listing->id);
            }

            return [
                'listing_id' => $listing->id,
                'paths' => $listing->images()->pluck('image_url')->filter()->unique()->values()->all(),
            ];
        });

        $failedDeletes = [];
        $disk = Storage::disk((string) config('campus.listing_image_disk', 'public'));
        foreach ($removal['paths'] as $path) {
            try {
                if ($disk->exists($path) && ! $disk->delete($path) && $disk->exists($path)) {
                    $failedDeletes[] = $path;
                }
            } catch (Throwable $exception) {
                report($exception);
                $failedDeletes[] = $path;
            }
        }

        if ($failedDeletes !== []) {
            report(new RuntimeException('Some listing image files could not be removed for listing '.$removal['listing_id'].'.'));

            return response()->json([
                'message' => 'The listing is hidden while photo removal is pending. Retry the cleanup from this report.',
                'warning' => 'Some photo files could not be deleted from storage. The image records were retained so cleanup can be retried.',
                'content_deleted' => false,
            ]);
        }

        DB::transaction(function () use ($report, $removal): void {
            $lockedReport = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedReport->report_status === 'resolved', 409, 'Resolve the listing report before completing content removal.');
            $listing = Listing::query()->whereKey($removal['listing_id'])->lockForUpdate()->firstOrFail();
            if ($listing->admin_content_deleted_at !== null) {
                return;
            }
            abort_unless($listing->admin_content_deletion_started_at !== null, 409, 'Listing content removal has not been started.');

            SqlFile::execute('listings/delete_images', ['listing_id' => $listing->id]);
            SqlFile::execute('listings/complete_content_removal', [
                'listing_id' => $listing->id,
                'content_deleted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'The listing was removed from the marketplace. Its item details and report history were retained, and its photos were deleted.',
            'listing_status' => 'archived',
            'content_deleted' => true,
        ]);
    }
}
