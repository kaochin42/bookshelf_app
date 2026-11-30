<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReadingPlanManagementTest extends TestCase
{
    use RefreshDatabase;

    /** 所有者は進行中の計画の編集画面を表示できる */
    public function test_owner_can_view_edit_form(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('reading-plans.edit', $plan))->assertOk();
    }

    /** 所有者は期日を更新でき、一覧へ遷移する */
    public function test_owner_can_update_target_date(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id]);
        $newDate = today()->addDays(10);

        $response = $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => $newDate->toDateString(),
        ]);

        $response->assertRedirect(route('reading-plans.index'));
        $response->assertSessionHas('success', '読書計画を更新しました。');
        $this->assertSame($newDate->toDateString(), $plan->fresh()->target_date->toDateString());
    }

    /** 期日を今日に変更できる */
    public function test_owner_can_update_target_date_to_today(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->toDateString(),
        ]);

        $response->assertRedirect(route('reading-plans.index'));
        $this->assertSame(today()->toDateString(), $plan->fresh()->target_date->toDateString());
    }

    /** 期日を過去に変更するとエラーになり、期日は変わらない */
    public function test_cannot_update_target_date_to_past(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id]);
        $originalDate = $plan->target_date->toDateString();

        $response = $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->subDay()->toDateString(),
        ]);

        $response->assertSessionHasErrors(['target_date' => '期日は今日以降の日付を指定してください。']);
        $this->assertSame($originalDate, $plan->fresh()->target_date->toDateString());
    }

    /** 期限切れの計画の期日を未来に変更すると、進行中に戻る */
    public function test_expired_plan_returns_to_in_progress_when_date_extended(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->expired()->create(['user_id' => $user->id]);

        $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->addDays(5)->toDateString(),
        ]);

        $this->assertSame(ReadingPlanStatus::InProgress, $plan->fresh()->status);
    }

    /** 期限切れの計画の期日を過去のままにすると、期限切れのまま */
    public function test_expired_plan_stays_expired_when_date_is_past(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->expired()->create(['user_id' => $user->id]);

        $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->subDays(2)->toDateString(),
        ]);

        $this->assertSame(ReadingPlanStatus::Expired, $plan->fresh()->status);
    }

    /** 進行中に戻した計画は、バッチを実行しても再び期限切れにならない */
    public function test_restored_plan_is_not_expired_again_by_batch(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->expired()->create(['user_id' => $user->id]);

        $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->addDays(5)->toDateString(),
        ]);
        $this->artisan('reading-plans:process');

        $this->assertSame(ReadingPlanStatus::InProgress, $plan->fresh()->status);
    }

    /** 読了済みの計画の編集画面は403 */
    public function test_completed_plan_edit_form_is_forbidden(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->completed()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('reading-plans.edit', $plan))->assertForbidden();
    }

    /** 読了済みの計画は更新できない（403） */
    public function test_completed_plan_cannot_be_updated(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->completed()->create(['user_id' => $user->id]);
        $originalDate = $plan->target_date->toDateString();

        $response = $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->addDays(10)->toDateString(),
        ]);

        $response->assertForbidden();
        $this->assertSame($originalDate, $plan->fresh()->target_date->toDateString());
    }

    /** 他人の計画の編集画面は403 */
    public function test_cannot_view_edit_form_of_other_users_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();

        $this->actingAs($user)->get(route('reading-plans.edit', $plan))->assertForbidden();
    }

    /** 他人の計画は更新できない（403） */
    public function test_cannot_update_other_users_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();
        $originalDate = $plan->target_date->toDateString();

        $response = $this->actingAs($user)->put(route('reading-plans.update', $plan), [
            'target_date' => today()->addDays(10)->toDateString(),
        ]);

        $response->assertForbidden();
        $this->assertSame($originalDate, $plan->fresh()->target_date->toDateString());
    }

    /** 他人の計画は削除できない（403） */
    public function test_cannot_delete_other_users_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();

        $this->actingAs($user)->delete(route('reading-plans.destroy', $plan))->assertForbidden();

        $this->assertDatabaseHas('reading_plans', ['id' => $plan->id]);
    }

    /** 他人の計画は読了にできない（403） */
    public function test_cannot_complete_other_users_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();

        $this->actingAs($user)->post(route('reading-plans.complete', $plan))->assertForbidden();

        $this->assertSame(ReadingPlanStatus::InProgress, $plan->fresh()->status);
    }

    /** 所有者は計画を読了にでき、読了日が今日になる */
    public function test_owner_can_complete_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('reading-plans.complete', $plan));

        $response->assertRedirect(route('reading-plans.index'));
        $response->assertSessionHas('success', '読書計画を完了しました。');
        $plan = $plan->fresh();
        $this->assertSame(ReadingPlanStatus::Completed, $plan->status);
        $this->assertSame(today()->toDateString(), $plan->completed_at->toDateString());
    }

    /** 期限切れの計画も読了にできる */
    public function test_owner_can_complete_expired_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->expired()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('reading-plans.complete', $plan));

        $this->assertSame(ReadingPlanStatus::Completed, $plan->fresh()->status);
    }

    /** 所有者は計画を削除でき、一覧へ遷移する */
    public function test_owner_can_delete_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->delete(route('reading-plans.destroy', $plan));

        $response->assertRedirect(route('reading-plans.index'));
        $response->assertSessionHas('success', '読書計画を削除しました。');
        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
    }

    /** 書籍を削除すると、その書籍の読書計画も一緒に削除される */
    public function test_deleting_book_deletes_its_reading_plans(): void
    {
        $book = Book::factory()->create();
        $plan = ReadingPlan::factory()->create(['book_id' => $book->id]);

        $book->delete();

        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
    }
}
