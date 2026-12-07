<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\SqlFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NavigationSummaryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $summary = SqlFile::select('navigation/summary', [
            'notification_user_id' => $userId,
            'message_sender_id' => $userId,
            'message_buyer_id' => $userId,
            'message_seller_id' => $userId,
            'transaction_buyer_id' => $userId,
            'transaction_seller_id' => $userId,
            'listing_seller_id' => $userId,
        ])[0];

        return response()->json([
            'unread_notifications' => (int) $summary->unread_notifications,
            'unread_messages' => (int) $summary->unread_messages,
            'active_transactions' => (int) $summary->active_transactions,
            'available_listings' => (int) $summary->available_listings,
        ]);
    }
}
