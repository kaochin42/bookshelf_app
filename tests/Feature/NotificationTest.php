<?php

namespace Tests\Feature;

use App\Enums\ReminderTiming;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    /** 指定ユーザーに、指定の書籍名・タイミングの通知を1件作る */
    private function createNotificationFor(User $user, string $bookTitle, ReminderTiming $timing): void
    {
        $book = Book::factory()->create(['title' => $bookTitle]);
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id]);

        $user->notify(new ReadingPlanReminder($plan, $timing));
    }

    /** ゲストは通知一覧からログイン画面へ遷移する */
    public function test_guest_is_redirected_from_notification_index_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    /** ゲストは通知を既読にできず、ログイン画面へ遷移する */
    public function test_guest_cannot_mark_notification_as_read(): void
    {
        $this->post(route('notifications.read', 'dummy-id'))->assertRedirect(route('login'));
    }

    /** 通知がないときは、空の表示になる */
    public function test_index_shows_empty_message_without_notifications(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('通知はありません。');
    }

    /** 一覧には自分の通知だけが表示される */
    public function test_index_shows_only_own_notifications(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createNotificationFor($user, '自分宛ての本', ReminderTiming::OnDueDate);
        $this->createNotificationFor($otherUser, '他人宛ての本', ReminderTiming::OnDueDate);

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $response->assertOk();
        $response->assertSee('自分宛ての本');
        $response->assertDontSee('他人宛ての本');
    }

    /** 通知を既読にすると、一覧へ遷移して既読になる */
    public function test_user_can_mark_notification_as_read(): void
    {
        $user = User::factory()->create();
        $this->createNotificationFor($user, '既読にする本', ReminderTiming::OnDueDate);
        $notification = $user->notifications()->first();

        $response = $this->actingAs($user)->post(route('notifications.read', $notification->id));

        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('success', '通知を既読にしました。');
        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** 既読にした通知も、一覧に残る */
    public function test_read_notification_remains_in_index(): void
    {
        $user = User::factory()->create();
        $this->createNotificationFor($user, '既読後も残る本', ReminderTiming::ThreeDaysBefore);
        $user->notifications()->first()->markAsRead();

        $this->actingAs($user)->get(route('notifications.index'))
            ->assertSee('既読後も残る本');
    }

    /** 他人の通知は既読にできず、404になる */
    public function test_cannot_mark_other_users_notification_as_read(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createNotificationFor($otherUser, '他人宛ての本', ReminderTiming::OnDueDate);
        $notification = $otherUser->notifications()->first();

        $this->actingAs($user)->post(route('notifications.read', $notification->id))->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }
}
