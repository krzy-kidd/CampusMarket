<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use App\Notifications\UnreadMessageReminderEmail;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UnreadMessageReminderTest extends TestCase
{
    public function test_old_unread_message_sends_one_in_app_and_email_reminder_per_conversation(): void
    {
        Notification::fake();
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $seller = User::factory()->create(['email_verified_at' => now()]);
        $category = Category::query()->firstOrCreate(['category_name' => 'Reminder test books']);
        $listing = Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Reminder test textbook',
            'description' => 'Testing an unread message reminder.',
            'price' => '100.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $buyer->id,
            'message_text' => 'Is this still available?',
            'sent_at' => now()->subMinutes(31),
        ]);

        Artisan::call('messages:send-unread-reminders');

        $this->assertDatabaseHas('message_reminder_sends', [
            'user_id' => $seller->id,
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $seller->id,
            'notification_type' => 'unread_message_reminder',
        ]);
        Notification::assertSentTo($seller, UnreadMessageReminderEmail::class);

        Artisan::call('messages:send-unread-reminders');
        $this->assertDatabaseCount('message_reminder_sends', 1);
        $this->assertDatabaseCount('notifications', 1);
        Notification::assertSentToTimes($seller, UnreadMessageReminderEmail::class, 1);
    }

    public function test_blocked_conversation_does_not_send_unread_reminders(): void
    {
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $seller = User::factory()->create(['email_verified_at' => now()]);
        $category = Category::query()->firstOrCreate(['category_name' => 'Blocked reminder books']);
        $listing = Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Blocked reminder textbook',
            'description' => 'Testing that blocks suppress reminders.',
            'price' => '100.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $buyer->id,
            'message_text' => 'Old unread message.',
            'sent_at' => now()->subMinutes(31),
        ]);
        $this->actingAs($seller)->postJson('/api/auth/conversations/'.$conversation->id.'/block')->assertOk();

        Artisan::call('messages:send-unread-reminders');

        $this->assertDatabaseCount('message_reminder_sends', 0);
        $this->assertDatabaseCount('notifications', 0);
    }
}
