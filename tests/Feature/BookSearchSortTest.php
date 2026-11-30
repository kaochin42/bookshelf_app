<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookSearchSortTest extends TestCase
{
    use RefreshDatabase;

    /** タイトルの一部に一致する書籍だけが表示される */
    public function test_keyword_matches_title_partially(): void
    {
        Book::factory()->create(['title' => 'Laravel入門', 'author' => 'Taylor']);
        Book::factory()->create(['title' => 'Vue入門', 'author' => 'Evan']);

        $response = $this->get(route('books.index', ['keyword' => 'Laravel']));

        $response->assertOk();
        $response->assertSee('Laravel入門');
        $response->assertDontSee('Vue入門');
    }

    /** 著者名の一部に一致する書籍も表示される */
    public function test_keyword_matches_author_partially(): void
    {
        Book::factory()->create(['title' => '本A', 'author' => 'Taylor Otwell']);
        Book::factory()->create(['title' => '本B', 'author' => 'Evan You']);

        $response = $this->get(route('books.index', ['keyword' => 'Otwell']));

        $response->assertSee('本A');
        $response->assertDontSee('本B');
    }

    /** キーワードが空なら、すべての書籍が表示される */
    public function test_empty_keyword_shows_all_books(): void
    {
        Book::factory()->create(['title' => '本A']);
        Book::factory()->create(['title' => '本B']);

        $response = $this->get(route('books.index', ['keyword' => '']));

        $response->assertSee('本A');
        $response->assertSee('本B');
    }

    /** 選んだジャンルに紐づく書籍だけが表示される */
    public function test_genre_filter_shows_only_books_in_genre(): void
    {
        $novel = Genre::factory()->create(['name' => '小説']);
        $tech = Genre::factory()->create(['name' => '技術書']);
        Book::factory()->create(['title' => '小説の本'])->genres()->attach($novel);
        Book::factory()->create(['title' => '技術の本'])->genres()->attach($tech);

        $response = $this->get(route('books.index', ['genre' => $novel->id]));

        $response->assertSee('小説の本');
        $response->assertDontSee('技術の本');
    }

    /** キーワードとジャンルを組み合わせると、両方に合う書籍だけが表示される */
    public function test_keyword_and_genre_can_be_combined(): void
    {
        $genreA = Genre::factory()->create(['name' => 'ジャンルA']);
        $genreB = Genre::factory()->create(['name' => 'ジャンルB']);
        Book::factory()->create(['title' => 'Laravel入門'])->genres()->attach($genreA);
        Book::factory()->create(['title' => 'Laravel応用'])->genres()->attach($genreB);
        Book::factory()->create(['title' => 'Vue入門'])->genres()->attach($genreA);

        $response = $this->get(route('books.index', ['keyword' => 'Laravel', 'genre' => $genreA->id]));

        $response->assertSee('Laravel入門');
        $response->assertDontSee('Laravel応用');
        $response->assertDontSee('Vue入門');
    }

    /** 該当する書籍がないときは、0件の表示になる */
    public function test_no_match_shows_empty_message(): void
    {
        Book::factory()->create(['title' => 'Laravel入門']);

        $response = $this->get(route('books.index', ['keyword' => '存在しないキーワード']));

        $response->assertOk();
        $response->assertSee('書籍が見つかりませんでした。');
        $response->assertSee('検索結果: 0件');
    }

    /** 存在しないジャンルIDを指定しても、エラーにならず0件の表示になる */
    public function test_nonexistent_genre_shows_zero_results(): void
    {
        Book::factory()->create(['title' => 'Laravel入門']);

        $response = $this->get(route('books.index', ['genre' => 9999]));

        $response->assertOk();
        $response->assertSee('書籍が見つかりませんでした。');
    }

    /** ページを送っても、検索条件が引き継がれる */
    public function test_search_conditions_are_kept_in_pagination(): void
    {
        Book::factory()->count(11)->create(['author' => 'Taylor']);

        $response = $this->get(route('books.index', ['keyword' => 'Taylor', 'sort' => 'title']));

        $response->assertSee('検索結果: 11件');
        $nextPageUrl = $response->viewData('books')->nextPageUrl();
        $this->assertStringContainsString('keyword=Taylor', $nextPageUrl);
        $this->assertStringContainsString('sort=title', $nextPageUrl);
    }

    /** 2ページ目には、残りの1件が表示される */
    public function test_second_page_shows_remaining_books(): void
    {
        Book::factory()->count(11)->create(['author' => 'Taylor']);

        $response = $this->get(route('books.index', ['keyword' => 'Taylor', 'page' => 2]));

        $this->assertCount(1, $response->viewData('books'));
    }

    /** 並び順の指定がないときは、新しい順になる */
    public function test_default_sort_is_newest_first(): void
    {
        Book::factory()->create(['title' => 'Old Book', 'created_at' => now()->subDays(2)]);
        Book::factory()->create(['title' => 'New Book', 'created_at' => now()]);
        Book::factory()->create(['title' => 'Mid Book', 'created_at' => now()->subDay()]);

        $this->get(route('books.index'))
            ->assertSeeInOrder(['New Book', 'Mid Book', 'Old Book']);
    }

    /** sort=newest は新しい順になる */
    public function test_sort_newest(): void
    {
        Book::factory()->create(['title' => 'Old Book', 'created_at' => now()->subDays(2)]);
        Book::factory()->create(['title' => 'New Book', 'created_at' => now()]);

        $this->get(route('books.index', ['sort' => 'newest']))
            ->assertSeeInOrder(['New Book', 'Old Book']);
    }

    /** sort=oldest は古い順になる */
    public function test_sort_oldest(): void
    {
        Book::factory()->create(['title' => 'Old Book', 'created_at' => now()->subDays(2)]);
        Book::factory()->create(['title' => 'New Book', 'created_at' => now()]);

        $this->get(route('books.index', ['sort' => 'oldest']))
            ->assertSeeInOrder(['Old Book', 'New Book']);
    }

    /** sort=title はタイトルの昇順になる */
    public function test_sort_title(): void
    {
        Book::factory()->create(['title' => 'Cherry']);
        Book::factory()->create(['title' => 'Apple']);
        Book::factory()->create(['title' => 'Banana']);

        $this->get(route('books.index', ['sort' => 'title']))
            ->assertSeeInOrder(['Apple', 'Banana', 'Cherry']);
    }

    /** sort=rating は平均評価が高い順になり、レビューのない書籍は最後になる */
    public function test_sort_rating_puts_books_without_reviews_last(): void
    {
        $highBook = Book::factory()->create(['title' => 'High Rated']);
        $lowBook = Book::factory()->create(['title' => 'Low Rated']);
        Book::factory()->create(['title' => 'No Review']);
        Review::factory()->create(['book_id' => $highBook->id, 'rating' => 5, 'comment' => '良い']);
        Review::factory()->create(['book_id' => $lowBook->id, 'rating' => 3, 'comment' => '普通']);

        $this->get(route('books.index', ['sort' => 'rating']))
            ->assertSeeInOrder(['High Rated', 'Low Rated', 'No Review']);
    }

    /** 不正な並び順を指定すると、新しい順になる */
    public function test_invalid_sort_falls_back_to_newest(): void
    {
        Book::factory()->create(['title' => 'Old Book', 'created_at' => now()->subDays(2)]);
        Book::factory()->create(['title' => 'New Book', 'created_at' => now()]);

        $this->get(route('books.index', ['sort' => 'unknown']))
            ->assertSeeInOrder(['New Book', 'Old Book']);
    }
}
