<?php

namespace App\Support;

use App\Models\Transaction;
use App\Models\User;

final class TransactionAccess
{
    public static function ensureActiveAccount(User $user): void
    {
        abort_unless($user->account_status === 'active', 403, 'An active account is required to manage a transaction.');
    }

    public static function ensureParticipant(Transaction $transaction, User $user): void
    {
        abort_unless(
            $transaction->buyer_id === $user->id || $transaction->seller_id === $user->id,
            404,
            'This transaction was not found.',
        );
    }
}
