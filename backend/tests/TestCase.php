<?php

namespace Tests;

use App\Models\Listing;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesMySqlSchema;

abstract class TestCase extends BaseTestCase
{
    use UsesMySqlSchema;

    public function actingAs(UserContract $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        return $this;
    }

    /**
     * Execute pending DB::afterCommit callbacks, which cannot run while the test
     * transaction is open, so notification assertions can observe them.
     */
    protected function runAfterCommitCallbacks(): void
    {
        $connection = DB::connection();
        app('db.transactions')->commit(
            $connection->getName(),
            $connection->transactionLevel(),
            0,
        );
    }

    protected function createCompletedTransaction(Listing $listing, User $buyer, User $seller): Transaction
    {
        $transaction = Transaction::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'agreed_price' => $listing->price,
        ]);
        $transaction->update([
            'transaction_status' => 'meetup_arranged',
            'meetup_date' => now()->addDay()->toDateString(),
            'meetup_time' => '12:00',
            'meetup_location' => 'Main library entrance',
            'buyer_meetup_confirmed_at' => now(),
            'seller_meetup_confirmed_at' => now(),
            'payment_method' => 'cash',
            'buyer_payment_method_confirmed_at' => now(),
            'seller_payment_method_confirmed_at' => now(),
            'buyer_payment_confirmed_at' => now(),
            'seller_payment_confirmed_at' => now(),
        ]);
        $transaction->update([
            'transaction_status' => 'completed',
            'buyer_completion_confirmed_at' => now(),
            'seller_completion_confirmed_at' => now(),
            'completed_at' => now(),
        ]);

        return $transaction;
    }

    protected function confirmPaymentMethodAndPayments(
        int $transactionId,
        User $buyer,
        User $seller,
        string $paymentMethod = 'cash',
    ): void {
        $this->actingAs($seller)
            ->postJson('/api/auth/transactions/'.$transactionId.'/payment-method', [
                'payment_method' => $paymentMethod,
            ])->assertOk();
        $this->actingAs($buyer)
            ->postJson('/api/auth/transactions/'.$transactionId.'/payment-method', [
                'payment_method' => $paymentMethod,
            ])->assertOk();
        $this->actingAs($buyer)
            ->postJson('/api/auth/transactions/'.$transactionId.'/payment-confirmation')
            ->assertOk();
        $this->actingAs($seller)
            ->postJson('/api/auth/transactions/'.$transactionId.'/payment-confirmation')
            ->assertOk();
    }
}
