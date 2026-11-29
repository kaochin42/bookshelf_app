<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadingPlanTest extends TestCase
{
    use RefreshDatabase;

    /** ゲストは読書計画一覧からログイン画面へ遷移する */
    public function test_guest_is_redirected_from_reading_plan_index_to_login(): void
    {
        $this->get(route('reading-plans.index'))->assertRedirect(route('login'));
    }

    /** 一覧には自分の計画だけが表示される */
    public function test_index_shows_only_own_reading_plans(): void
    {
        $user = User::factory()->create();
        $ownBook = Book::factory()->create(['title' => '自分の計画の本']);
        $otherBook = Book::factory()->create(['title' => '他人の計画の本']);
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $ownBook->id]);
        ReadingPlan::factory()->create(['book_id' => $otherBook->id]);

        $response = $this->actingAs($user)->get(route('reading-plans.index'));

        $response->assertOk();
        $response->assertSee('自分の計画の本');
        $response->assertDontSee('他人の計画の本');
    }

    /** 状態を指定すると、その状態の計画だけが表示される */
    public function test_index_filters_by_status(): void
    {
        $user = User::factory()->create();
        $inProgressBook = Book::factory()->create(['title' => '進行中の本']);
        $completedBook = Book::factory()->create(['title' => '完了済みの本']);
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $inProgressBook->id]);
        ReadingPlan::factory()->completed()->create(['user_id' => $user->id, 'book_id' => $completedBook->id]);

        $response = $this->actingAs($user)->get(route('reading-plans.index', ['status' => 'completed']));

        $response->assertSee('完了済みの本');
        $response->assertDontSee('進行中の本');
    }

    /** 作成画面の書籍プルダウンには、進行中の計画がある書籍も含めて全書籍が表示される */
    public function test_create_form_shows_all_books(): void
    {
        $user = User::factory()->create();
        $plannedBook = Book::factory()->create(['title' => '計画済みの本']);
        Book::factory()->create(['title' => '未計画の本']);
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $plannedBook->id]);

        $response = $this->actingAs($user)->get(route('reading-plans.create'));

        $response->assertSee('計画済みの本');
        $response->assertSee('未計画の本');
    }

    /** 計画を作成すると進行中で保存され、一覧へ遷移する */
    public function test_user_can_create_reading_plan(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => $book->id,
            'target_date' => today()->addDays(5)->toDateString(),
        ]);

        $response->assertRedirect(route('reading-plans.index'));
        $response->assertSessionHas('success', '読書計画を作成しました。');
        $this->assertDatabaseHas('reading_plans', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'status' => ReadingPlanStatus::InProgress->value,
        ]);
    }

    /** 期日が今日の計画は作成できる */
    public function test_user_can_create_reading_plan_with_today_as_target_date(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => $book->id,
            'target_date' => today()->toDateString(),
        ]);

        $response->assertRedirect(route('reading-plans.index'));
        $this->assertDatabaseCount('reading_plans', 1);
    }

    /** 期日が過去の計画は作成できない */
    public function test_cannot_create_reading_plan_with_past_target_date(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => $book->id,
            'target_date' => today()->subDay()->toDateString(),
        ]);

        $response->assertSessionHasErrors(['target_date' => '期日は今日以降の日付を指定してください。']);
        $this->assertDatabaseCount('reading_plans', 0);
    }

    /** 書籍と期日が未入力だと作成できない */
    public function test_cannot_create_reading_plan_without_required_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('reading-plans.store'), []);

        $response->assertSessionHasErrors([
            'book_id' => '書籍を選択してください。',
            'target_date' => '期日は必須です。',
        ]);
    }

    /** 存在しない書籍は選べない */
    public function test_cannot_create_reading_plan_with_nonexistent_book(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => 9999,
            'target_date' => today()->addDay()->toDateString(),
        ]);

        $response->assertSessionHasErrors(['book_id' => '選択された書籍は存在しません。']);
    }

    /** 同じ書籍に進行中の計画がある場合は作成できない */
    public function test_cannot_create_duplicate_in_progress_plan_for_same_book(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id]);

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => $book->id,
            'target_date' => today()->addDays(3)->toDateString(),
        ]);

        $response->assertSessionHasErrors(['book_id' => 'この書籍は既に進行中の読書計画が存在します。']);
        $this->assertDatabaseCount('reading_plans', 1);
    }

    /** 同じ書籍の計画が完了済みなら、新しく作成できる */
    public function test_can_create_plan_for_book_with_completed_plan(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        ReadingPlan::factory()->completed()->create(['user_id' => $user->id, 'book_id' => $book->id]);

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => $book->id,
            'target_date' => today()->addDays(3)->toDateString(),
        ]);

        $response->assertRedirect(route('reading-plans.index'));
        $this->assertDatabaseCount('reading_plans', 2);
    }

    /** 他のユーザーが同じ書籍に進行中の計画を持っていても、作成できる */
    public function test_other_users_in_progress_plan_does_not_block_creation(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        ReadingPlan::factory()->create(['book_id' => $book->id]);

        $response = $this->actingAs($user)->post(route('reading-plans.store'), [
            'book_id' => $book->id,
            'target_date' => today()->addDays(3)->toDateString(),
        ]);

        $response->assertRedirect(route('reading-plans.index'));
        $this->assertDatabaseCount('reading_plans', 2);
    }
}
