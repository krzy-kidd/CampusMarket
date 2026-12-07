<?php

namespace App\Console\Commands;

use App\Support\SqlFile;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SendMeetupReminders extends Command
{
    protected $signature = 'transactions:send-meetup-reminders';

    protected $description = 'Notify both participants before an arranged campus meetup';

    public function handle(): int
    {
        $campusNow = Carbon::now(config('campus.meetup_timezone'));
        $currentTime = $campusNow->toDateTimeString();
        $twoHourCutoff = $campusNow->copy()->addHours(2)->toDateTimeString();
        $dayCutoff = $campusNow->copy()->addHours(24)->toDateTimeString();
        $reminders = [
            [
                'window' => '24-hour',
                'list_query' => 'transactions/list_due_meetup_reminders_24h',
                'claim_query' => 'transactions/claim_meetup_reminder_24h',
                'bindings' => [
                    'two_hour_cutoff' => $twoHourCutoff,
                    'day_cutoff' => $dayCutoff,
                ],
                'message' => 'Your campus meetup is within the next 24 hours.',
            ],
            [
                'window' => '2-hour',
                'list_query' => 'transactions/list_due_meetup_reminders_2h',
                'claim_query' => 'transactions/claim_meetup_reminder_2h',
                'bindings' => [
                    'current_time' => $currentTime,
                    'two_hour_cutoff' => $twoHourCutoff,
                ],
                'message' => 'Your campus meetup is within the next 2 hours.',
            ],
        ];
        $createdCount = 0;

        foreach ($reminders as $reminder) {
            foreach (SqlFile::select($reminder['list_query'], $reminder['bindings']) as $candidate) {
                $claimed = DB::transaction(function () use ($candidate, $reminder): bool {
                    $claimBindings = [
                        ...$reminder['bindings'],
                        'transaction_id' => $candidate->id,
                        'sent_at' => now(),
                    ];
                    if (SqlFile::execute($reminder['claim_query'], $claimBindings) !== 1) {
                        return false;
                    }

                    $message = $reminder['message'].' Scheduled for '
                        .$candidate->meetup_date.' at '
                        .substr((string) $candidate->meetup_time, 0, 5)
                        .' at '.$candidate->meetup_location.'.';
                    foreach ([$candidate->buyer_id, $candidate->seller_id] as $userId) {
                        SqlFile::execute('notifications/insert', [
                            'user_id' => $userId,
                            'notification_type' => 'transaction_update',
                            'message' => $message,
                            'action_url' => '/transactions/'.$candidate->id,
                            'created_at' => now(),
                        ]);
                    }

                    return true;
                });

                if ($claimed) {
                    $createdCount += 2;
                }
            }
        }

        $this->components->info("Created {$createdCount} meetup reminder notification(s).");

        return self::SUCCESS;
    }
}
