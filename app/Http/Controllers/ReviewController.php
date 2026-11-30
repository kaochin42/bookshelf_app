<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewRequest;
use App\Models\Book;
use App\Models\Review;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ReviewController extends Controller
{
    /**
     * レビュー投稿（認証必須）
     *
     * @param  ReviewRequest  $request  検証済みの評価・コメント
     * @param  Book  $book  レビュー対象の書籍
     * @return RedirectResponse 書籍詳細へのリダイレクト
     */
    public function store(ReviewRequest $request, Book $book): RedirectResponse
    {
        Review::create([
            'book_id' => $book->id,
            'user_id' => auth()->id(),
            'rating' => $request->validated()['rating'],
            'comment' => $request->validated()['comment'] ?? null,
        ]);

        return redirect()->route('books.show', $book)
            ->with('success', 'レビューを投稿しました。');
    }

    /**
     * レビュー編集画面（投稿者のみ）
     *
     * @param  Review  $review  編集対象のレビュー
     * @return View レビュー編集画面
     */
    public function edit(Review $review): View
    {
        $this->authorize('update', $review);

        $review->load('book');

        return view('reviews.edit', compact('review'));
    }

    /**
     * レビュー更新（投稿者のみ）
     *
     * @param  ReviewRequest  $request  検証済みの評価・コメント
     * @param  Review  $review  更新対象のレビュー
     * @return RedirectResponse 書籍詳細へのリダイレクト
     */
    public function update(ReviewRequest $request, Review $review): RedirectResponse
    {
        $this->authorize('update', $review);

        $review->update([
            'rating' => $request->validated()['rating'],
            'comment' => $request->validated()['comment'] ?? null,
        ]);

        return redirect()->route('books.show', $review->book)
            ->with('success', 'レビューを更新しました。');
    }

    /**
     * レビュー削除（投稿者のみ）。いいねはcascadeで削除される
     *
     * @param  Review  $review  削除対象のレビュー
     * @return RedirectResponse 書籍詳細へのリダイレクト
     */
    public function destroy(Review $review): RedirectResponse
    {
        $this->authorize('delete', $review);

        $book = $review->book;
        $review->delete();

        return redirect()->route('books.show', $book)
            ->with('success', 'レビューを削除しました。');
    }
}
