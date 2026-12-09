<?php

namespace App\Http\Controllers;

use App\Models\Genre;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * マイ読書レポートを表示する(認証必須)
     *
     * @param  Request  $request  ログイン中のユーザーを含むリクエスト
     * @return View マイ読書レポート画面
     */
    public function index(Request $request): View
    {
        $reviews = $request->user()
            ->reviews()
            ->with('book.genres')
            ->get();

        $stats = [
            'summary' => [
                'total_reviews' => $reviews->count(),
                'books_read' => $reviews->pluck('book_id')->unique()->count(),
                'average_rating' => (float) $reviews->avg('rating'),
            ],
            'rating_distribution' => $this->ratingDistribution($reviews),
            'top_rated_books' => $this->topRatedBooks($reviews),
            'genre_ratings' => $this->genreRatings($reviews),
        ];

        return view('reports.index', compact('stats'));
    }

    /**
     * 1〜5星ごとのレビュー件数(星の数の昇順、0件の星も含む)
     *
     * @param  Collection  $reviews  ログインユーザーのレビュー
     * @return Collection 星1〜5の件数(5要素)
     */
    private function ratingDistribution(Collection $reviews): Collection
    {
        return collect(range(1, 5))
            ->map(fn (int $rating): int => $reviews->where('rating', $rating)->count());
    }

    /**
     * 高評価書籍TOP5(4星以上)。同じ書籍は最新のレビューの評価を1回だけ使い(同じ秒ならIDが大きい方を最新とする)、同点は書籍IDの昇順
     *
     * @param  Collection  $reviews  ログインユーザーのレビュー
     * @return Collection 書籍のid・title・author・ratingを持つ配列(最大5件)
     */
    private function topRatedBooks(Collection $reviews): Collection
    {
        return $reviews
            ->sortBy([['created_at', 'desc'], ['id', 'desc']])
            ->unique('book_id')
            ->where('rating', '>=', 4)
            ->sortBy([['rating', 'desc'], ['book_id', 'asc']])
            ->take(5)
            ->map(fn (Review $review): array => [
                'id' => $review->book->id,
                'title' => $review->book->title,
                'author' => $review->book->author,
                'rating' => $review->rating,
            ])
            ->values();
    }

    /**
     * ジャンル別評価傾向TOP5。複数ジャンルの書籍は、付いているすべてのジャンルに数える。同点はジャンルIDの昇順
     *
     * @param  Collection  $reviews  ログインユーザーのレビュー
     * @return Collection ジャンルのid・name・count・average_ratingを持つ配列(最大5件)
     */
    private function genreRatings(Collection $reviews): Collection
    {
        return $reviews
            ->flatMap(fn (Review $review) => $review->book->genres->map(fn (Genre $genre): array => [
                'id' => $genre->id,
                'name' => $genre->name,
                'rating' => $review->rating,
            ]))
            ->groupBy('id')
            ->map(fn (Collection $group): array => [
                'id' => $group->first()['id'],
                'name' => $group->first()['name'],
                'count' => $group->count(),
                'average_rating' => $group->avg('rating'),
            ])
            ->sortBy([['average_rating', 'desc'], ['id', 'asc']])
            ->take(5)
            ->values();
    }
}
