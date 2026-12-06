<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IsbnSearchTest extends TestCase
{
    use RefreshDatabase;

    /** Google Books が、指定の書籍情報を1件返すように偽装する */
    private function fakeGoogleBooks(array $volumeInfo): void
    {
        Http::fake([
            '*' => Http::response(['items' => [['volumeInfo' => $volumeInfo]]], 200),
        ]);
    }

    /** ゲストはISBN検索を使えず、ログイン画面へ遷移する */
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('books.isbn', '9784101010014'))->assertRedirect(route('login'));
    }

    /** 書籍が見つかると、フォームに入れる項目がJSONで返る */
    public function test_returns_book_info_when_found(): void
    {
        $this->fakeGoogleBooks([
            'title' => '吾輩は猫である',
            'authors' => ['夏目漱石'],
            'publishedDate' => '2012-06-23',
            'description' => '説明文',
            'imageLinks' => ['thumbnail' => 'https://example.com/cover.jpg'],
        ]);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertOk();
        $response->assertExactJson([
            'title' => '吾輩は猫である',
            'author' => '夏目漱石',
            'published_date' => '2012-06-23',
            'description' => '説明文',
            'image_url' => 'https://example.com/cover.jpg',
        ]);
    }

    /** Google Books には、ISBNを指定した検索が送られる */
    public function test_sends_isbn_query_to_google_books(): void
    {
        $this->fakeGoogleBooks(['title' => 'テスト']);

        $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        Http::assertSent(fn (Request $request): bool => $request['q'] === 'isbn:9784101010014');
    }

    /** 複数の著者は「、」でつながる */
    public function test_multiple_authors_are_joined(): void
    {
        $this->fakeGoogleBooks(['title' => 'テスト', 'authors' => ['岸見一郎', '古賀史健']]);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784478025819'));

        $response->assertJsonPath('author', '岸見一郎、古賀史健');
    }

    /** 出版日が「年」だけのときは、1月1日にそろえる */
    public function test_published_date_with_year_only_is_normalized(): void
    {
        $this->fakeGoogleBooks(['title' => 'テスト', 'publishedDate' => '2012']);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertJsonPath('published_date', '2012-01-01');
    }

    /** 出版日が「年-月」のときは、1日にそろえる */
    public function test_published_date_with_year_and_month_is_normalized(): void
    {
        $this->fakeGoogleBooks(['title' => 'テスト', 'publishedDate' => '2012-06']);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertJsonPath('published_date', '2012-06-01');
    }

    /** 出版日がないときは、nullになる */
    public function test_missing_published_date_is_null(): void
    {
        $this->fakeGoogleBooks(['title' => 'テスト']);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertJsonPath('published_date', null);
    }

    /** 画像のURLが http のときは、https に変換する */
    public function test_thumbnail_url_is_converted_to_https(): void
    {
        $this->fakeGoogleBooks([
            'title' => 'テスト',
            'imageLinks' => ['thumbnail' => 'http://books.google.com/cover.jpg'],
        ]);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertJsonPath('image_url', 'https://books.google.com/cover.jpg');
    }

    /** 該当する書籍がないときは、404と日本語のエラーが返る */
    public function test_returns_404_when_not_found(): void
    {
        Http::fake(['*' => Http::response(['totalItems' => 0], 200)]);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9780000000000'));

        $response->assertNotFound();
        $response->assertExactJson(['error' => '書籍が見つかりませんでした。']);
    }

    /** 13桁でないISBNは、Google Booksを呼ばずに400が返る */
    public function test_returns_400_when_isbn_is_not_13_digits(): void
    {
        Http::fake();

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '123'));

        $response->assertStatus(400);
        $response->assertExactJson(['error' => 'ISBNは13桁で入力してください。']);
        Http::assertNothingSent();
    }

    /** 13文字でも数字以外が混じっていると、400が返る */
    public function test_returns_400_when_isbn_contains_non_digits(): void
    {
        Http::fake();

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '978410101001X'));

        $response->assertStatus(400);
        Http::assertNothingSent();
    }

    /** 通信エラー（タイムアウトなど）のときは、500と日本語のエラーが返る */
    public function test_returns_500_on_connection_error(): void
    {
        Http::fake(fn () => throw new ConnectionException('タイムアウト'));

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertStatus(500);
        $response->assertExactJson(['error' => 'API通信エラーが発生しました。']);
    }

    /** Google Books側が失敗（429以外。例: 503）したときは、500が返る */
    public function test_returns_500_when_google_books_responds_with_failure(): void
    {
        Http::fake(['*' => Http::response(['error' => 'unavailable'], 503)]);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertStatus(500);
        $response->assertExactJson(['error' => 'API通信エラーが発生しました。']);
    }

    /** Google Booksの利用上限（429）に当たったときは、429とAPIキー設定の案内が返る */
    public function test_returns_429_when_google_books_quota_is_exceeded(): void
    {
        Http::fake(['*' => Http::response(['error' => 'quota'], 429)]);

        $response = $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        $response->assertStatus(429);
        $response->assertExactJson([
            'error' => 'Google Books API のクォータを超過しました。.env に GOOGLE_BOOKS_API_KEY を設定してください。',
        ]);
    }

    /** .env にAPIキーがあるときは、Google Booksへのリクエストにキーが付く */
    public function test_api_key_is_sent_when_configured(): void
    {
        config(['services.google_books.key' => 'test-api-key']);
        $this->fakeGoogleBooks(['title' => 'テスト']);

        $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        Http::assertSent(fn (Request $request): bool => $request['key'] === 'test-api-key');
    }

    /** APIキーがないときは、リクエストにキーを付けない */
    public function test_api_key_is_not_sent_when_not_configured(): void
    {
        config(['services.google_books.key' => null]);
        $this->fakeGoogleBooks(['title' => 'テスト']);

        $this->actingAs(User::factory()->create())->getJson(route('books.isbn', '9784101010014'));

        Http::assertSent(fn (Request $request): bool => ! isset($request['key']));
    }
}
