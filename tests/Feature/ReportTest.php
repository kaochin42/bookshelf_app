<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    /** 指定ユーザーが指定の書籍に付けたレビューを1件作る */
    private function createReview(User $user, Book $book, int $rating, array $overrides = []): Review
    {
        return Review::factory()->create(array_merge([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => $rating,
        ], $overrides));
    }

    /** ログイン中のユーザーとしてレポートを開き、画面に渡された統計を返す */
    private function fetchStats(User $user): array
    {
        $response = $this->actingAs($user)->get(route('reports.index'));
        $response->assertOk();

        return $response->viewData('stats');
    }

    /** ゲストはマイ読書レポートからログイン画面へ遷移する */
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));
    }

    /** レビューがないときは、統計が0・空で表示される */
    public function test_empty_state_when_user_has_no_reviews(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('reports.index'));
        $stats = $response->viewData('stats');

        $response->assertSee('4星以上の書籍がありません');
        $response->assertSee('ジャンルが設定された書籍のレビューがありません');
        $this->assertSame(0, $stats['summary']['total_reviews']);
        $this->assertSame(0, $stats['summary']['books_read']);
        $this->assertSame(0.0, $stats['summary']['average_rating']);
        $this->assertSame([0, 0, 0, 0, 0], $stats['rating_distribution']->all());
        $this->assertCount(0, $stats['top_rated_books']);
        $this->assertCount(0, $stats['genre_ratings']);
    }

    /** 基本サマリー: 総レビュー数は全レビュー、読了冊数は重複なしの書籍数、平均は全レビューの平均 */
    public function test_summary_counts_reviews_and_unique_books(): void
    {
        $user = User::factory()->create();
        $bookA = Book::factory()->create();
        $bookB = Book::factory()->create();
        $this->createReview($user, $bookA, 5);
        $this->createReview($user, $bookA, 3);
        $this->createReview($user, $bookB, 4);

        $summary = $this->fetchStats($user)['summary'];

        $this->assertSame(3, $summary['total_reviews']);
        $this->assertSame(2, $summary['books_read']);
        $this->assertEqualsWithDelta(4.0, $summary['average_rating'], 0.001);
    }

    /** 評価分布: 1〜5星の件数が並び、0件の星も含まれる */
    public function test_rating_distribution_includes_zero_counts(): void
    {
        $user = User::factory()->create();
        foreach ([1, 2, 2, 5] as $rating) {
            $this->createReview($user, Book::factory()->create(), $rating);
        }

        $distribution = $this->fetchStats($user)['rating_distribution'];

        $this->assertSame([1, 2, 0, 0, 1], $distribution->all());
    }

    /** 他のユーザーのレビューは、集計に含まれない */
    public function test_other_users_reviews_are_not_included(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $genre = Genre::factory()->create();
        $ownBook = Book::factory()->create(['title' => '自分が評価した本']);
        $otherBook = Book::factory()->create(['title' => '他人が評価した本']);
        $ownBook->genres()->attach($genre);
        $otherBook->genres()->attach($genre);
        $this->createReview($user, $ownBook, 4);
        $this->createReview($otherUser, $otherBook, 5);

        $stats = $this->fetchStats($user);

        $this->assertSame(1, $stats['summary']['total_reviews']);
        $this->assertSame([0, 0, 0, 1, 0], $stats['rating_distribution']->all());
        $this->assertSame(['自分が評価した本'], $stats['top_rated_books']->pluck('title')->all());
        $this->assertSame(1, $stats['genre_ratings']->first()['count']);
    }

    /** 高評価書籍TOP5: 4星以上だけが、評価の高い順に並ぶ */
    public function test_top_rated_books_include_only_four_stars_or_more_sorted_by_rating(): void
    {
        $user = User::factory()->create();
        $this->createReview($user, Book::factory()->create(['title' => '4星の本']), 4);
        $this->createReview($user, Book::factory()->create(['title' => '3星の本']), 3);
        $this->createReview($user, Book::factory()->create(['title' => '5星の本']), 5);

        $topBooks = $this->fetchStats($user)['top_rated_books'];

        $this->assertSame(['5星の本', '4星の本'], $topBooks->pluck('title')->all());
        $this->assertSame([5, 4], $topBooks->pluck('rating')->all());
    }

    /** 高評価書籍TOP5: 項目は id・title・author・rating で、Bladeが使う0始まりの番号になる */
    public function test_top_rated_books_have_expected_keys_and_zero_based_index(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => '人を動かす', 'author' => 'D・カーネギー']);
        $this->createReview($user, $book, 5);

        $topBooks = $this->fetchStats($user)['top_rated_books'];

        $this->assertSame(
            ['id' => $book->id, 'title' => '人を動かす', 'author' => 'D・カーネギー', 'rating' => 5],
            $topBooks->get(0)
        );
    }

    /** 高評価書籍TOP5: 最大5件で、同点なら書籍IDの小さい順 */
    public function test_top_rated_books_are_limited_to_five_with_book_id_tiebreak(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(6)->create();
        $books->each(fn (Book $book) => $this->createReview($user, $book, 5));

        $topBooks = $this->fetchStats($user)['top_rated_books'];

        $this->assertCount(5, $topBooks);
        $this->assertSame($books->take(5)->pluck('id')->all(), $topBooks->pluck('id')->all());
    }

    /** 高評価書籍TOP5: 同じ書籍に複数レビューがあるときは、最新のレビューの評価を1回だけ使う */
    public function test_top_rated_books_use_latest_review_once_per_book(): void
    {
        $user = User::factory()->create();
        $improvedBook = Book::factory()->create(['title' => '評価が上がった本']);
        $droppedBook = Book::factory()->create(['title' => '評価が下がった本']);
        $this->createReview($user, $improvedBook, 2, ['created_at' => now()->subDays(2)]);
        $this->createReview($user, $improvedBook, 5, ['created_at' => now()]);
        $this->createReview($user, $droppedBook, 5, ['created_at' => now()->subDays(2)]);
        $this->createReview($user, $droppedBook, 2, ['created_at' => now()]);

        $topBooks = $this->fetchStats($user)['top_rated_books'];

        $this->assertSame(['評価が上がった本'], $topBooks->pluck('title')->all());
        $this->assertSame([5], $topBooks->pluck('rating')->all());
    }

    /** 高評価書籍TOP5: 同じ秒に作られたレビューが複数あるときは、IDが大きい方を最新として扱う */
    public function test_top_rated_books_use_larger_id_as_latest_when_created_at_is_same(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => '同じ秒にレビューした本']);
        $sameTime = now();
        $this->createReview($user, $book, 2, ['created_at' => $sameTime]);
        $this->createReview($user, $book, 5, ['created_at' => $sameTime]);

        $topBooks = $this->fetchStats($user)['top_rated_books'];

        $this->assertSame(['同じ秒にレビューした本'], $topBooks->pluck('title')->all());
        $this->assertSame([5], $topBooks->pluck('rating')->all());
    }

    /** ジャンル別評価傾向: ジャンルごとの件数と平均が、平均の高い順に並ぶ */
    public function test_genre_ratings_have_count_and_average_sorted_by_average(): void
    {
        $user = User::factory()->create();
        $lowGenre = Genre::factory()->create(['name' => '低評価ジャンル']);
        $highGenre = Genre::factory()->create(['name' => '高評価ジャンル']);
        $lowBook1 = Book::factory()->create();
        $lowBook2 = Book::factory()->create();
        $highBook = Book::factory()->create();
        $lowBook1->genres()->attach($lowGenre);
        $lowBook2->genres()->attach($lowGenre);
        $highBook->genres()->attach($highGenre);
        $this->createReview($user, $lowBook1, 2);
        $this->createReview($user, $lowBook2, 4);
        $this->createReview($user, $highBook, 5);

        $genreRatings = $this->fetchStats($user)['genre_ratings'];

        $this->assertSame(['高評価ジャンル', '低評価ジャンル'], $genreRatings->pluck('name')->all());
        $this->assertSame(1, $genreRatings->get(0)['count']);
        $this->assertEqualsWithDelta(5.0, $genreRatings->get(0)['average_rating'], 0.001);
        $this->assertSame(2, $genreRatings->get(1)['count']);
        $this->assertEqualsWithDelta(3.0, $genreRatings->get(1)['average_rating'], 0.001);
    }

    /** ジャンル別評価傾向: 複数ジャンルが付いた書籍のレビューは、付いているすべてのジャンルに数える */
    public function test_review_counts_for_every_genre_of_the_book(): void
    {
        $user = User::factory()->create();
        $genreA = Genre::factory()->create();
        $genreB = Genre::factory()->create();
        $book = Book::factory()->create();
        $book->genres()->attach([$genreA->id, $genreB->id]);
        $this->createReview($user, $book, 4);

        $genreRatings = $this->fetchStats($user)['genre_ratings'];

        $this->assertCount(2, $genreRatings);
        $this->assertSame([1, 1], $genreRatings->pluck('count')->all());
        $this->assertEqualsWithDelta(4.0, $genreRatings->get(0)['average_rating'], 0.001);
        $this->assertEqualsWithDelta(4.0, $genreRatings->get(1)['average_rating'], 0.001);
    }

    /** ジャンル別評価傾向: 平均が同点なら、ジャンルIDの小さい順 */
    public function test_genre_ratings_with_same_average_are_sorted_by_genre_id(): void
    {
        $user = User::factory()->create();
        $lowIdGenre = Genre::factory()->create();
        $highIdGenre = Genre::factory()->create();
        $lowIdBook = Book::factory()->create();
        $highIdBook = Book::factory()->create();
        $lowIdBook->genres()->attach($lowIdGenre);
        $highIdBook->genres()->attach($highIdGenre);
        // IDの大きいジャンルのレビューを先に作り、作成順の影響を受けないことを確かめる
        $this->createReview($user, $highIdBook, 4);
        $this->createReview($user, $lowIdBook, 4);

        $genreRatings = $this->fetchStats($user)['genre_ratings'];

        $this->assertSame([$lowIdGenre->id, $highIdGenre->id], $genreRatings->pluck('id')->all());
    }

    /** ジャンル別評価傾向: 最大5件までになる */
    public function test_genre_ratings_are_limited_to_five(): void
    {
        $user = User::factory()->create();
        $genres = Genre::factory()->count(6)->create();
        $genres->each(function (Genre $genre) use ($user): void {
            $book = Book::factory()->create();
            $book->genres()->attach($genre);
            $this->createReview($user, $book, 3);
        });

        $genreRatings = $this->fetchStats($user)['genre_ratings'];

        $this->assertCount(5, $genreRatings);
        $this->assertSame($genres->take(5)->pluck('id')->all(), $genreRatings->pluck('id')->all());
    }

    /** ジャンルのない書籍のレビューは、ジャンル別評価傾向には含まれない */
    public function test_books_without_genres_are_not_in_genre_ratings(): void
    {
        $user = User::factory()->create();
        $this->createReview($user, Book::factory()->create(), 4);

        $stats = $this->fetchStats($user);

        $this->assertCount(0, $stats['genre_ratings']);
        $this->assertSame(1, $stats['summary']['total_reviews']);
    }

    /** 画面には、書籍名とジャンル名が表示される */
    public function test_report_page_displays_titles_and_genre_names(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '表示確認ジャンル']);
        $book = Book::factory()->create(['title' => '表示確認の本']);
        $book->genres()->attach($genre);
        $this->createReview($user, $book, 5);

        $response = $this->actingAs($user)->get(route('reports.index'));

        $response->assertSee('表示確認の本');
        $response->assertSee('表示確認ジャンル');
    }
}
