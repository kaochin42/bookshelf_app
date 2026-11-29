<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** 作成者は自分の書籍の編集画面を開ける */
    public function test_owner_can_open_edit_form(): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->get(route('books.edit', $book))->assertOk();
    }

    /** ゲストは書籍を登録できず、ログイン画面へ遷移する */
    public function test_guest_cannot_store_book(): void
    {
        $genre = Genre::factory()->create();

        $response = $this->post(route('books.store'), [
            'title' => 'テスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9784000000001',
            'genres' => [$genre->id],
        ]);

        $response->assertRedirect(route('login'));
        $this->assertDatabaseCount('books', 0);
    }

    /** ゲストは編集画面を開けず、ログイン画面へ遷移する */
    public function test_guest_cannot_open_edit_form(): void
    {
        $book = Book::factory()->create();

        $this->get(route('books.edit', $book))->assertRedirect(route('login'));
    }

    /** ゲストは書籍を更新できず、ログイン画面へ遷移する */
    public function test_guest_cannot_update_book(): void
    {
        $genre = Genre::factory()->create();
        $book = Book::factory()->create(['title' => '元のタイトル']);

        $response = $this->put(route('books.update', $book), [
            'title' => '書き換えたタイトル',
            'author' => 'テスト著者',
            'isbn' => $book->isbn,
            'genres' => [$genre->id],
        ]);

        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('books', ['id' => $book->id, 'title' => '元のタイトル']);
    }

    /** ゲストは書籍を削除できず、ログイン画面へ遷移する */
    public function test_guest_cannot_delete_book(): void
    {
        $book = Book::factory()->create();

        $this->delete(route('books.destroy', $book))->assertRedirect(route('login'));

        $this->assertDatabaseHas('books', ['id' => $book->id]);
    }
}
