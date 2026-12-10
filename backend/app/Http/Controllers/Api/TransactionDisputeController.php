<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Support\AdminNotifier;
use App\Support\SqlFile;
use App\Support\TransactionAccess;
use App\Support\TransactionActivity;
use App\Support\TransactionPresenter;
use App\Support\UploadedImageGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TransactionDisputeController extends Controller
{
    public function dispute(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        if (isset($validated['evidence']) && $validated['evidence'] !== null) {
            UploadedImageGuard::ensureWithinPixelLimits($validated['evidence'], 'evidence');
        }

        $evidencePath = null;
        try {
            $transaction = DB::transaction(function () use ($request, $transaction, $user, $validated, &$evidencePath): Transaction {
                $transaction = Transaction::query()
                    ->whereKey($transaction->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                abort_unless($transaction->buyer_id === $user->id || $transaction->seller_id === $user->id, 404, 'This transaction was not found.');
                abort_unless($transaction->transaction_status === 'meetup_arranged', 409, 'Only a meetup-arranged transaction can be disputed.');
                abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');

                $otherParticipantId = $user->id === $transaction->buyer_id
                    ? $transaction->seller_id
                    : $transaction->buyer_id;
                if ($request->hasFile('evidence')) {
                    $storedEvidencePath = $request->file('evidence')->store('report-evidence', 'local');
                    if (! is_string($storedEvidencePath) || $storedEvidencePath === '') {
                        throw new RuntimeException('Failed to store transaction dispute evidence.');
                    }
                    $evidencePath = $storedEvidencePath;
                }
                SqlFile::execute('reports/insert_transaction_dispute', [
                    'reporter_id' => $user->id,
                    'reported_user_id' => $otherParticipantId,
                    'listing_id' => $transaction->listing_id,
                    'transaction_id' => $transaction->id,
                    'reason' => trim($validated['reason']),
                    'description' => trim($validated['description']),
                    'evidence_path' => $evidencePath,
                ]);

                SqlFile::execute('transactions/dispute', [
                    'transaction_id' => $transaction->id,
                    'disputed_at' => now(),
                ]);
                $transaction->refresh();
                TransactionActivity::recordEvent($transaction, $user, 'transaction_disputed', 'A participant reported a problem. The transaction is paused for administrator review.');
                TransactionActivity::recordConversationMessage($transaction, $user, 'A participant reported a problem. The transaction is paused for administrator review.');

                return $transaction->fresh([
                    'listing:id,title,listing_status,quantity_available',
                    'buyer:id,first_name,last_name,profile_photo_path',
                    'seller:id,first_name,last_name,profile_photo_path',
                    'events.actor:id,first_name,last_name',
                    'reports',
                ]);
            });
        } catch (Throwable $exception) {
            if ($evidencePath !== null) {
                Storage::disk('local')->delete($evidencePath);
            }
            throw $exception;
        }

        AdminNotifier::send('A transaction was reported and needs admin dispute review.', 'email_admin_dispute_reviews');

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function disputeEvidence(Request $request, Transaction $transaction): StreamedResponse
    {
        TransactionAccess::ensureParticipant($transaction, $request->user());
        $evidence = SqlFile::select('reports/find_dispute_evidence', [
            'transaction_id' => $transaction->id,
        ])[0] ?? null;
        abort_unless(
            $evidence !== null && $evidence->evidence_path !== null
                && Storage::disk('local')->exists($evidence->evidence_path),
            404,
        );

        return Storage::disk('local')->download($evidence->evidence_path);
    }
}
