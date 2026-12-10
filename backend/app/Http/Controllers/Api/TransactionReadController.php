<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Support\CursorGuard;
use App\Support\SqlFile;
use App\Support\TransactionAccess;
use App\Support\TransactionPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionReadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        $validated = $request->validate(['cursor' => ['nullable', 'string', 'max:512']]);
        CursorGuard::ensureValid($validated['cursor'] ?? null, ['updated_at', 'id']);
        $transactions = Transaction::query()
            ->where(fn (Builder $query) => $query
                ->where('buyer_id', $user->id)
                ->orWhere('seller_id', $user->id))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('transaction_history_hides')
                ->whereColumn('transaction_history_hides.transaction_id', 'transactions.id')
                ->where('transaction_history_hides.user_id', $user->id))
            ->with(['listing:id,title,listing_status,quantity_available', 'buyer:id,first_name,last_name,profile_photo_path', 'seller:id,first_name,last_name,profile_photo_path'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->cursorPaginate(20, ['*'], 'cursor', $validated['cursor'] ?? null);
        $activeCount = Transaction::query()
            ->where(fn (Builder $query) => $query
                ->where('buyer_id', $user->id)
                ->orWhere('seller_id', $user->id))
            ->whereIn('transaction_status', Transaction::ACTIVE_STATUSES)
            ->count();

        return response()->json([
            'active_count' => $activeCount,
            'transactions' => $transactions->getCollection()
                ->map(fn (Transaction $transaction): array => TransactionPresenter::present($transaction, $user->id)),
            'next_cursor' => $transactions->nextCursor()?->encode(),
        ]);
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);

        $transaction->load([
            'listing:id,title,listing_status,quantity_available',
            'buyer:id,first_name,last_name,profile_photo_path',
            'seller:id,first_name,last_name,profile_photo_path',
            'events.actor:id,first_name,last_name',
            'reports',
            'reviews' => fn ($query) => $query
                ->where(fn ($reviewQuery) => $reviewQuery
                    ->where('moderation_status', 'visible')
                    ->orWhere('reviewer_id', $user->id))
                ->with('reviewer:id,first_name,last_name'),
        ]);

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function hideFromHistory(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        abort_unless($transaction->transaction_status === 'completed', 409, 'Only completed transactions can be removed from your history.');

        SqlFile::execute('transactions/hide_from_history', [
            'user_id' => $user->id,
            'transaction_id' => $transaction->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['hidden' => true]);
    }
}
