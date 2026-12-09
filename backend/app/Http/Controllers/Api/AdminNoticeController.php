<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminNotice;
use App\Models\User;
use App\Notifications\AdminNoticeEmail;
use App\Support\AdminAuditLogger;
use App\Support\SqlFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class AdminNoticeController extends Controller
{
    public function recipients(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $search = trim((string) $request->query('search', ''));
        $scope = $actor->isActiveSuperAdmin() && $request->query('role') === 'admin'
            ? 'admin'
            : 'student';

        $recipients = User::query()
            ->with('admin:id,user_id,role,account_status')
            ->where('account_status', 'active')
            ->whereKeyNot($request->user()->id)
            ->when($scope === 'admin', fn ($query) => $query->whereHas('admin'))
            ->when($scope === 'student', fn ($query) => $query->whereDoesntHave('admin'))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($query) use ($like): void {
                    $query->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(25)
            ->get(['id', 'first_name', 'last_name', 'email']);

        return response()->json([
            'recipients' => $recipients->map(fn (User $user): array => [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'role' => $user->admin?->role ?? 'student',
            ])->values(),
            'scope' => $scope,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);

        $notices = AdminNotice::query()
            ->with([
                'sender:id,first_name,last_name,email',
                'sender.admin:id,user_id,role',
                'recipient:id,first_name,last_name,email',
                'recipient.admin:id,user_id,role',
            ])
            ->when(! $actor->isActiveSuperAdmin(), fn ($query) => $query->where('sender_id', $request->user()->id))
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (AdminNotice $notice): array => $this->presentNotice($notice));

        return response()->json(['notices' => $notices]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'subject' => is_string($request->input('subject')) ? trim($request->input('subject')) : $request->input('subject'),
            'body' => is_string($request->input('body')) ? trim($request->input('body')) : $request->input('body'),
        ]);

        $validated = $request->validate([
            'recipient_id' => ['required', 'integer'],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $actor = $this->actor($request);
        $recipient = User::query()->with('admin:id,user_id,role')->find($validated['recipient_id']);

        abort_if($recipient === null, 404, 'That account was not found.');
        abort_if($recipient->id === $request->user()->id, 422, 'You cannot send a notice to yourself.');
        abort_if($recipient->account_status !== 'active', 422, 'Notices can only be sent to active accounts.');
        if (! $actor->isActiveSuperAdmin()) {
            abort_if($recipient->admin !== null, 403, 'Only the Super Admin can send notices to administrators.');
        }

        $notice = DB::transaction(function () use ($request, $recipient, $validated): AdminNotice {
            $notice = AdminNotice::query()->create([
                'sender_id' => $request->user()->id,
                'recipient_id' => $recipient->id,
                'subject' => $validated['subject'],
                'body' => $validated['body'],
                'created_at' => now(),
            ]);

            SqlFile::execute('notifications/insert', [
                'user_id' => $recipient->id,
                'notification_type' => 'admin_notice',
                'message' => $validated['subject']."\n\n".$validated['body'],
                'action_url' => '/notifications',
                'created_at' => now(),
            ]);

            return $notice;
        });

        $sender = $request->user();
        $sendEmail = function () use ($recipient, $notice, $sender): void {
            try {
                $recipient->notify(new AdminNoticeEmail(
                    $notice->subject,
                    $notice->body,
                    trim($sender->first_name.' '.$sender->last_name),
                ));
            } catch (Throwable $exception) {
                report($exception);
            }
        };
        if (app()->runningUnitTests()) {
            $sendEmail();
        } else {
            defer($sendEmail);
        }

        AdminAuditLogger::record($request, 'admin_notice_sent', 'user', $recipient->id);

        return response()->json([
            'notice' => $this->presentNotice($notice->load([
                'sender:id,first_name,last_name,email',
                'sender.admin:id,user_id,role',
                'recipient:id,first_name,last_name,email',
                'recipient.admin:id,user_id,role',
            ])),
            'message' => 'Notice sent.',
        ], 201);
    }

    private function actor(Request $request): Admin
    {
        return Admin::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentNotice(AdminNotice $notice): array
    {
        return [
            'id' => $notice->id,
            'subject' => $notice->subject,
            'body' => $notice->body,
            'created_at' => $notice->created_at?->toIso8601String(),
            'sender' => $notice->sender === null ? null : [
                'id' => $notice->sender->id,
                'first_name' => $notice->sender->first_name,
                'last_name' => $notice->sender->last_name,
                'email' => $notice->sender->email,
                'role' => $notice->sender->admin?->role,
            ],
            'recipient' => $notice->recipient === null ? null : [
                'id' => $notice->recipient->id,
                'first_name' => $notice->recipient->first_name,
                'last_name' => $notice->recipient->last_name,
                'email' => $notice->recipient->email,
                'role' => $notice->recipient->admin?->role ?? 'student',
            ],
        ];
    }
}
