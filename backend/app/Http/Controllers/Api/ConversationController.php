<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Transaction;
use App\Models\User;
use App\Support\CursorGuard;
use App\Support\SqlFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConversationController extends Controller
{
    private const MESSAGE_PAGE_SIZE = 50;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $validated = $request->validate(['cursor' => ['nullable', 'string', 'max:512']]);
        CursorGuard::ensureValid($validated['cursor'] ?? null, ['updated_at', 'id']);

        $conversations = Conversation::query()
            ->where(fn (Builder $query) => $query
                ->where('buyer_id', $user->id)
                ->orWhere('seller_id', $user->id))
            ->with([
                'listing:id,title,price,listing_status',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'messages' => fn ($query) => $query->latest('id')->limit(1),
            ])
            ->withCount([
                'messages as unread_count' => fn ($query) => $query
                    ->where('sender_id', '<>', $user->id)
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->cursorPaginate(30, ['*'], 'cursor', $validated['cursor'] ?? null);
        $unreadCount = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where(fn (Builder $participants) => $participants
                ->where('conversations.buyer_id', $user->id)
                ->orWhere('conversations.seller_id', $user->id))
            ->where('messages.sender_id', '<>', $user->id)
            ->whereNull('messages.read_at')
            ->count();
        $blockRelationships = collect(SqlFile::select('users/list_block_relationships', [
            'current_user_for_other' => $user->id,
            'current_user_for_mine' => $user->id,
            'current_user_as_blocker' => $user->id,
            'current_user_as_blocked' => $user->id,
        ]))->keyBy('other_user_id');

        return response()->json([
            'unread_count' => $unreadCount,
            'conversations' => $conversations->getCollection()
                ->map(function (Conversation $conversation) use ($user, $blockRelationships): array {
                    $participant = $this->participantPayload($conversation, $user->id);
                    $blockState = $blockRelationships->get($participant['id']);

                    return [
                        'id' => $conversation->id,
                        'listing' => [
                            'id' => $conversation->listing->id,
                            'title' => $conversation->listing->title,
                            'listing_status' => $conversation->listing->listing_status,
                        ],
                        'participant' => $participant,
                        'messaging_blocked' => $blockState !== null,
                        'blocked_by_me' => (bool) ($blockState->blocked_by_me ?? false),
                        'last_message' => $this->messagePayload($conversation->messages->first()),
                        'unread_count' => $conversation->unread_count,
                        'updated_at' => $conversation->updated_at,
                    ];
                }),
            'next_cursor' => $conversations->nextCursor()?->encode(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $this->ensureVerifiedStudent($user);
        $validated = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
        ]);
        $messageText = $this->validatedMessageText($request);
        $expectedSellerId = Listing::query()->whereKey($validated['listing_id'])->value('seller_id');
        abort_if($expectedSellerId === null, 404, 'This listing was not found.');

        [$conversation, $message, $conversationCreated] = DB::transaction(function () use ($validated, $user, $messageText, $expectedSellerId): array {
            $participants = User::query()
                ->whereIn('id', [$user->id, $expectedSellerId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $buyer = $participants->get($user->id);
            $seller = $participants->get($expectedSellerId);
            $this->ensureActiveAccount($buyer?->account_status ?? '');
            $this->ensureVerifiedStudent($buyer);
            abort_unless($seller?->account_status === 'active', 409, 'This seller account is not currently active.');
            abort_unless($seller->isVerifiedForCurrentAcademicYear(), 409, 'This seller is not currently verified for the active academic year.');

            $listing = Listing::query()
                ->whereKey($validated['listing_id'])
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless((int) $listing->seller_id === (int) $expectedSellerId, 409, 'The listing seller changed. Refresh and try again.');
            abort_unless($listing->listing_status === 'available', 409, 'This listing is no longer available.');
            abort_if($listing->seller_id === $user->id, 403, 'You cannot message yourself about your own listing.');

            $conversation = Conversation::query()->firstOrCreate([
                'listing_id' => $listing->id,
                'buyer_id' => $user->id,
                'seller_id' => $listing->seller_id,
            ]);
            $conversationCreated = $conversation->wasRecentlyCreated;
            $conversation = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            abort_if($this->isBlockedRelationship($user->id, $listing->seller_id), 409, 'Messaging between these accounts is unavailable.');

            $message = $conversation->messages()->create([
                'sender_id' => $user->id,
                'message_text' => $messageText,
                'sent_at' => now(),
            ]);
            $conversation->touch();
            SqlFile::execute('notifications/insert', [
                'user_id' => $conversation->seller_id,
                'notification_type' => 'new_message',
                'message' => 'You received a new message about '.$listing->title.'.',
                'action_url' => '/messages/'.$conversation->id,
                'created_at' => now(),
            ]);

            return [$conversation, $message, $conversationCreated];
        });

        return response()->json([
            'conversation_id' => $conversation->id,
            'message' => $this->messagePayload($message),
        ], $conversationCreated ? 201 : 200);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $this->ensureParticipant($conversation, $user->id);
        $blockRelationships = collect(SqlFile::select('users/list_block_relationships', [
            'current_user_for_other' => $user->id,
            'current_user_for_mine' => $user->id,
            'current_user_as_blocker' => $user->id,
            'current_user_as_blocked' => $user->id,
        ]));
        $participantId = $conversation->buyer_id === $user->id
            ? (int) $conversation->seller_id
            : (int) $conversation->buyer_id;
        $blockState = $blockRelationships->first(fn (object $relationship): bool => (int) $relationship->other_user_id === $participantId);

        $user->loadMissing('admin:id,user_id');
        if ($user->admin === null) {
            $conversation->messages()
                ->where('sender_id', '<>', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        $messages = $conversation->messages()
            ->orderByDesc('id')
            ->cursorPaginate(
                self::MESSAGE_PAGE_SIZE,
                ['id', 'conversation_id', 'sender_id', 'message_text', 'sent_at', 'read_at'],
            );
        $conversation->load([
            'listing:id,title,price,listing_status',
            'buyer:id,first_name,last_name,profile_photo_path',
            'seller:id,first_name,last_name,profile_photo_path',
            'transaction:id,transaction_status,agreed_price',
        ]);

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'listing' => [
                    'id' => $conversation->listing->id,
                    'title' => $conversation->listing->title,
                    'price' => $conversation->listing->price,
                    'listing_status' => $conversation->listing->listing_status,
                ],
                'participant' => $this->participantPayload($conversation, $user->id),
                'messaging_blocked' => $blockState !== null,
                'blocked_by_me' => (bool) ($blockState->blocked_by_me ?? false),
                'current_user_role' => $conversation->buyer_id === $user->id ? 'buyer' : 'seller',
                'transaction' => $conversation->transaction
                    ? [
                        'id' => $conversation->transaction->id,
                        'transaction_status' => $conversation->transaction->transaction_status,
                        'agreed_price' => $conversation->transaction->agreed_price,
                    ]
                    : null,
            ],
            'messages' => $messages->getCollection()
                ->reverse()
                ->values()
                ->map(fn (Message $message): array => $this->messagePayload($message)),
            'next_cursor' => $messages->nextCursor()?->encode(),
        ]);
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $this->ensureParticipant($conversation, $user->id);
        if (! $this->hasActiveTransaction($conversation)) {
            $this->ensureVerifiedStudent($user);
        }
        $messageText = $this->validatedMessageText($request);

        $message = DB::transaction(function () use ($conversation, $user, $messageText): Message {
            $participants = User::query()
                ->whereIn('id', [$conversation->buyer_id, $conversation->seller_id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $currentUser = $participants->get($user->id);
            $this->ensureActiveAccount($currentUser?->account_status ?? '');
            $otherParticipantId = $conversation->buyer_id === $user->id
                ? (int) $conversation->seller_id
                : (int) $conversation->buyer_id;
            $otherParticipant = $participants->get($otherParticipantId);
            abort_unless($otherParticipant?->account_status === 'active', 409, 'Messaging is unavailable because the other account is not active.');

            $conversation = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $this->ensureParticipant($conversation, $user->id);
            if (! $this->hasActiveTransaction($conversation)) {
                $this->ensureVerifiedStudent($user);
                $this->ensureVerifiedStudent($otherParticipant);
            }
            $recipientId = $conversation->buyer_id === $user->id
                ? $conversation->seller_id
                : $conversation->buyer_id;
            abort_if($this->isBlockedRelationship($user->id, $recipientId), 409, 'Messaging between these accounts is unavailable.');

            $message = $conversation->messages()->create([
                'sender_id' => $user->id,
                'message_text' => $messageText,
                'sent_at' => now(),
            ]);
            $conversation->touch();
            SqlFile::execute('notifications/insert', [
                'user_id' => $recipientId,
                'notification_type' => 'new_message',
                'message' => 'You received a new message about '.$conversation->listing()->value('title').'.',
                'action_url' => '/messages/'.$conversation->id,
                'created_at' => now(),
            ]);

            return $message;
        });

        return response()->json([
            'message' => $this->messagePayload($message),
        ], 201);
    }

    public function block(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $this->ensureParticipant($conversation, $user->id);
        abort_if($user->admin()->exists(), 403, 'Administrator preview accounts cannot block students.');

        $blockedUserId = $conversation->buyer_id === $user->id
            ? (int) $conversation->seller_id
            : (int) $conversation->buyer_id;
        $blockedUser = User::query()->findOrFail($blockedUserId);
        abort_if($blockedUser->admin()->exists(), 403, 'Administrator accounts cannot be blocked here.');

        DB::transaction(function () use ($conversation, $user, $blockedUserId): void {
            $lockedConversation = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $this->ensureParticipant($lockedConversation, $user->id);
            SqlFile::execute('users/block_user', [
                'blocker_id' => $user->id,
                'blocked_user_id' => $blockedUserId,
                'created_at' => now(),
            ]);
        });

        return response()->json(['blocked_by_me' => true, 'messaging_blocked' => true]);
    }

    public function unblock(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $this->ensureParticipant($conversation, $user->id);
        abort_if($user->admin()->exists(), 403, 'Administrator preview accounts cannot unblock students.');

        $blockedUserId = $conversation->buyer_id === $user->id
            ? (int) $conversation->seller_id
            : (int) $conversation->buyer_id;
        SqlFile::execute('users/unblock_user', [
            'blocker_id' => $user->id,
            'blocked_user_id' => $blockedUserId,
        ]);
        $stillBlocked = $this->isBlockedRelationship($user->id, $blockedUserId);

        return response()->json(['blocked_by_me' => false, 'messaging_blocked' => $stillBlocked]);
    }

    public function olderMessages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->ensureActiveAccount($user->account_status);
        $this->ensureParticipant($conversation, $user->id);

        $validated = $request->validate(['cursor' => ['required', 'string', 'max:512']]);
        CursorGuard::ensureValid($validated['cursor'], ['id']);
        $messages = $conversation->messages()
            ->orderByDesc('id')
            ->cursorPaginate(
                self::MESSAGE_PAGE_SIZE,
                ['id', 'conversation_id', 'sender_id', 'message_text', 'sent_at', 'read_at'],
                'cursor',
                $validated['cursor'],
            );
        $user->loadMissing('admin:id,user_id');
        if ($user->admin === null) {
            $unreadMessages = $messages->getCollection()
                ->where('sender_id', '<>', $user->id)
                ->whereNull('read_at');

            if ($unreadMessages->isNotEmpty()) {
                $readAt = now();
                $unreadMessages->toQuery()->update(['read_at' => $readAt]);
                $unreadMessages->each(fn (Message $message) => $message->forceFill(['read_at' => $readAt]));
            }
        }

        return response()->json([
            'messages' => $messages->getCollection()
                ->reverse()
                ->values()
                ->map(fn (Message $message): array => $this->messagePayload($message)),
            'next_cursor' => $messages->nextCursor()?->encode(),
        ]);
    }

    private function ensureActiveAccount(string $accountStatus): void
    {
        abort_unless($accountStatus === 'active', 403, 'An active account is required to use private messages.');
    }

    private function ensureVerifiedStudent(?User $user): void
    {
        abort_unless(
            $user?->isVerifiedForCurrentAcademicYear(),
            403,
            'Verify your WMSU email and submit an approved COR for the current academic year before contacting other students.',
        );
    }

    private function hasActiveTransaction(Conversation $conversation): bool
    {
        return $conversation->transaction()
            ->whereIn('transaction_status', Transaction::ACTIVE_STATUSES)
            ->exists();
    }

    private function validatedMessageText(Request $request): string
    {
        $messageText = $request->input('message_text');
        if (is_string($messageText)) {
            $request->merge(['message_text' => trim($messageText)]);
        }

        $messageText = $request->validate([
            'message_text' => ['required', 'string', 'max:2000'],
        ])['message_text'];

        $secretTerms = '(?:password|passcode|pin|otp|one[- ]time(?:\\s+(?:password|code))?|verification code|cvv|cvc)';
        $messageRequestsSecret = preg_match(
            '/\\b(?:(?:can|could|would|will)\\s+you\\s+)?(?:please\\s+)?(?:send|share|give|tell|provide|text|forward)\\s+(?:me|us|to me|to us)\\b.{0,40}\\b'.$secretTerms.'\\b/i',
            $messageText,
        ) === 1 || preg_match(
            '/\\b(?:i|we)\\s+need\\b.{0,40}\\b'.$secretTerms.'\\b/i',
            $messageText,
        ) === 1;
        $messageContainsCode = preg_match(
            '/\\b(?:pin|passcode|cvv|cvc|otp|verification code|one[- ]time code)\\b\\s*(?:is|:|=)?\\s*\\d{3,8}\\b/i',
            $messageText,
        ) === 1;
        if ($messageRequestsSecret || $messageContainsCode) {
            throw ValidationException::withMessages([
                'message_text' => ['Do not ask for or share passwords, PINs, one-time codes, or card security codes in chat.'],
            ]);
        }

        return $messageText;
    }

    private function ensureParticipant(Conversation $conversation, int $userId): void
    {
        abort_unless(
            $conversation->buyer_id === $userId || $conversation->seller_id === $userId,
            404,
            'This conversation was not found.',
        );
    }

    private function isBlockedRelationship(int $firstUserId, int $secondUserId): bool
    {
        return (bool) SqlFile::select('users/is_blocked_relationship', [
            'first_blocker_id' => $firstUserId,
            'first_blocked_id' => $secondUserId,
            'second_blocker_id' => $secondUserId,
            'second_blocked_id' => $firstUserId,
        ])[0]->is_blocked;
    }

    private function participantPayload(Conversation $conversation, int $userId): array
    {
        $participant = $conversation->buyer_id === $userId
            ? $conversation->seller
            : $conversation->buyer;

        return [
            'id' => $participant->id,
            'first_name' => $participant->first_name,
            'last_name' => $participant->last_name,
            'profile_photo_url' => $participant->profilePhotoUrl(),
        ];
    }

    private function messagePayload(?Message $message): ?array
    {
        if (! $message) {
            return null;
        }

        return [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'message_text' => $message->message_text,
            'sent_at' => $message->sent_at,
            'read_at' => $message->read_at,
        ];
    }
}
