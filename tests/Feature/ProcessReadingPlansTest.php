<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProcessReadingPlansTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 今日の日付を固定する
        Carbon::setTestNow('2026-12-10 20:00:00');
    }

    /** 期日が昨日の進行中の計画は、期限切れになる */
    public function test_overdue_in_progress_plan_becomes_expired(): void
    {
        Notification::fake();
        $plan = ReadingPlan::factory()->create(['target_date' => today()->subDay()]);

        $this->artisan('reading-plans:process')->assertSuccessful();

        $this->assertSame(ReadingPlanStatus::Expired, $plan->fresh()->status);
    }

    /** 期日が今日の進行中の計画は、期限切れにならない */
    public function test_plan_due_today_stays_in_progress(): void
    {
        Notification::fake();
        $plan = ReadingPlan::factory()->create(['target_date' => today()]);

        $this->artisan('reading-plans:process');

        $this->assertSame(ReadingPlanStatus::InProgress, $plan->fresh()->status);
    }

    /** 完了済みの計画は、期日を過ぎても状態が変わらない */
    public function test_completed_plan_is_not_expired(): void
    {
        Notification::fake();
        $plan = ReadingPlan::factory()->completed()->create(['target_date' => today()->subDays(10)]);

        $this->artisan('reading-plans:process');

        $this->assertSame(ReadingPlanStatus::Completed, $plan->fresh()->status);
    }

    /** 実行結果として、期限切れにした件数と送信件数が表示される */
    public function test_command_outputs_counts(): void
    {
        Notification::fake();
        ReadingPlan::factory()->create(['target_date' => today()->subDay()]);
        ReadingPlan::factory()->create(['target_date' => today()->addDays(3)]);

        $this->artisan('reading-plans:process')
            ->expectsOutput('期限切れにした計画: 1件')
            ->expectsOutput('送信したリマインダー: 1件')
            ->assertSuccessful();
    }

    /** 期日の3日前の進行中の計画に、リマインダーが送られる */
    public function test_reminder_is_sent_three_days_before(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)]);

        $this->artisan('reading-plans:process');

        Notification::assertSentTo($user, ReadingPlanReminder::class);
    }

    /** 期日が当日の進行中の計画に、リマインダーが送られる */
    public function test_reminder_is_sent_on_due_date(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => today()]);

        $this->artisan('reading-plans:process');

        Notification::assertSentTo($user, ReadingPlanReminder::class);
    }

    /** 期日の3日後（期限切れ）の計画に、リマインダーが送られる */
    public function test_reminder_is_sent_three_days_after_for_expired_plan(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        ReadingPlan::factory()->expired()->create(['user_id' => $user->id, 'target_date' => today()->subDays(3)]);

        $this->artisan('reading-plans:process');

        Notification::assertSentTo($user, ReadingPlanReminder::class);
    }

    /** 期日が3日前の進行中の計画は、同じ実行で期限切れになり、3日後の通知も送られる */
    public function test_in_progress_plan_three_days_overdue_is_expired_and_notified(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => today()->subDays(3)]);

        $this->artisan('reading-plans:process');

        $this->assertSame(ReadingPlanStatus::Expired, $plan->fresh()->status);
        Notification::assertSentToTimes($user, ReadingPlanReminder::class, 1);
    }

    /** 対象外の計画には通知が送られない（7日後・完了済み・2日前・4日前など） */
    public function test_no_reminder_is_sent_for_non_target_plans(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => today()->addDays(7)]);
        ReadingPlan::factory()->completed()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)]);
        ReadingPlan::factory()->completed()->create(['user_id' => $user->id, 'target_date' => today()->subDays(3)]);
        ReadingPlan::factory()->expired()->create(['user_id' => $user->id, 'target_date' => today()->subDays(2)]);
        ReadingPlan::factory()->expired()->create(['user_id' => $user->id, 'target_date' => today()->subDays(4)]);
        ReadingPlan::factory()->expired()->create(['user_id' => $user->id, 'target_date' => today()->addDays(3)]);

        $this->artisan('reading-plans:process');

        Notification::assertNothingSent();
    }

    /** 通知は計画の持ち主にだけ送られる */
    public function test_reminder_is_sent_only_to_plan_owner(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        ReadingPlan::factory()->create(['user_id' => $owner->id, 'target_date' => today()]);

        $this->artisan('reading-plans:process');

        Notification::assertSentTo($owner, ReadingPlanReminder::class);
        Notification::assertNotSentTo($otherUser, ReadingPlanReminder::class);
    }

    /** 保存される通知には、タイミング・見出し・本文（書籍名つき）が入る */
    public function test_stored_notification_contains_timing_title_and_body(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => today()]);

        $this->artisan('reading-plans:process');

        $data = $user->notifications()->first()->data;
        $this->assertSame('on_due_date', $data['timing']);
        $this->assertSame('読書計画 — 本日が期限', $data['title']);
        $this->assertSame(
            "「{$plan->book->title}」は本日が期限です。\n読了済みなら完了登録を、もう少し必要なら期限を変更してください。",
            $data['body']
        );
    }
}
