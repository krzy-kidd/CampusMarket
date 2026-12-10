<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;
use App\Support\AdminNotifier;
use App\Support\UploadedImageGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const REASONS = [
        'Spam or misleading listing',
        'Prohibited item',
        'Inappropriate content',
        'Safety concern',
        'Other',
    ];

    public function index(Request $request): JsonResponse
    {
        $reports = Report::query()
            ->with(['listing:id,title', 'reportedUser:id,first_name,last_name'])
            ->where('reporter_id', $request->user()->id)
            ->latest('created_at')
            ->paginate(20);

        return response()->json($reports);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->account_status === 'active', 403, 'Your account is not active.');
        abort_if(! $user->hasVerifiedEmail(), 403, 'Verify your WMSU email address before submitting reports.');

        if (is_string($request->input('description'))) {
            $request->merge(['description' => trim($request->input('description'))]);
        }

        $validated = $request->validate([
            'reported_user_id' => ['nullable', 'integer', 'exists:users,id', 'required_without_all:listing_id,transaction_id'],
            'listing_id' => ['nullable', 'integer', 'exists:listings,id', 'required_without_all:reported_user_id,transaction_id'],
            'transaction_id' => ['nullable', 'integer', 'exists:transactions,id'],
            'reason' => ['required', 'string', 'max:150', Rule::in(self::REASONS)],
            'description' => ['required', 'string', 'max:5000'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        if (isset($validated['evidence']) && $validated['evidence'] !== null) {
            UploadedImageGuard::ensureWithinPixelLimits($validated['evidence'], 'evidence');
        }
        if (filled($validated['transaction_id'] ?? null)) {
            throw ValidationException::withMessages([
                'transaction_id' => ['Submit transaction disputes through the transaction dispute action so the transaction can be paused for review.'],
            ]);
        }

        $description = $validated['description'];
        $evidencePath = null;

        try {
            $report = DB::transaction(function () use ($request, $user, $validated, $description, &$evidencePath): Report {
                $reporter = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                abort_unless($reporter->account_status === 'active', 403, 'Your account is not active.');
                $reportedUserId = isset($validated['reported_user_id']) ? (int) $validated['reported_user_id'] : null;
                if (isset($validated['listing_id'])) {
                    $listing = Listing::query()->lockForUpdate()->findOrFail($validated['listing_id']);
                    if ($listing->listing_status !== 'available') {
                        abort(404);
                    }
                    abort_if($listing->seller_id === $user->id, 403, 'You cannot report your own listing.');
                    if ($reportedUserId !== null && $reportedUserId !== $listing->seller_id) {
                        throw ValidationException::withMessages(['reported_user_id' => ['The reported user must own the selected listing.']]);
                    }
                    $reportedUserId = $listing->seller_id;
                }

                abort_if($reportedUserId === $user->id, 403, 'You cannot report yourself.');
                if (isset($validated['reported_user_id'])
                    && ! isset($validated['listing_id'])
                    && ! filled($validated['transaction_id'] ?? null)) {
                    User::query()->whereKey($reportedUserId)->firstOrFail();
                    $hasRelationship = Transaction::query()
                        ->where(fn ($query) => $query
                            ->where('buyer_id', $user->id)->where('seller_id', $reportedUserId)
                            ->orWhere(fn ($nested) => $nested->where('seller_id', $user->id)->where('buyer_id', $reportedUserId)))
                        ->exists();
                    abort_unless($hasRelationship, 403, 'A direct user report requires a transaction relationship.');
                }

                $openReports = Report::query()
                    ->where('reporter_id', $user->id)
                    ->where('reason', $validated['reason'])
                    ->whereIn('report_status', ['pending', 'in_review']);

                if (isset($validated['listing_id'])) {
                    $openReports->where('listing_id', $validated['listing_id']);
                    $duplicateMessage = 'You already have an open report for this listing and reason.';
                } else {
                    $openReports->whereNull('listing_id')
                        ->whereNull('transaction_id')
                        ->where('reported_user_id', $reportedUserId);
                    $duplicateMessage = 'You already have an open report for this user and reason.';
                }

                abort_if($openReports->exists(), 409, $duplicateMessage);

                if ($request->hasFile('evidence')) {
                    $storedEvidencePath = $request->file('evidence')->store('report-evidence', 'local');
                    if (! is_string($storedEvidencePath) || $storedEvidencePath === '') {
                        throw new RuntimeException('Failed to store report evidence.');
                    }
                    $evidencePath = $storedEvidencePath;
                }

                return Report::query()->create([
                    'reporter_id' => $user->id,
                    'reported_user_id' => $reportedUserId,
                    'listing_id' => $validated['listing_id'] ?? null,
                    'reason' => $validated['reason'],
                    'description' => $description,
                    'evidence_path' => $evidencePath,
                    'report_status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($evidencePath !== null) {
                Storage::disk('local')->delete($evidencePath);
            }
            throw $exception;
        }

        AdminNotifier::send('A new marketplace report was submitted and is ready for review.', 'email_admin_marketplace_reports');

        return response()->json([
            'message' => 'Your report was submitted for review.',
            'report' => [
                'id' => $report->id,
                'listing_id' => $report->listing_id,
                'reported_user_id' => $report->reported_user_id,
                'report_status' => $report->report_status,
                'created_at' => $report->created_at,
            ],
        ], 201);
    }

    public function evidence(Request $request, Report $report): StreamedResponse
    {
        abort_unless($report->reporter_id === $request->user()->id, 403);
        abort_unless($report->evidence_path !== null && Storage::disk('local')->exists($report->evidence_path), 404);

        return Storage::disk('local')->download($report->evidence_path);
    }

    public function adminEvidence(Request $request, Report $report): StreamedResponse
    {
        $user = $request->user();
        $admin = $user->admin;
        if ($admin !== null) {
            $admin->setRelation('user', $user);
        }
        abort_unless($admin?->isActiveVerificationAdmin() === true, 403);
        abort_unless($report->evidence_path !== null && Storage::disk('local')->exists($report->evidence_path), 404);

        return Storage::disk('local')->download($report->evidence_path);
    }
}
