<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class FavoriteController extends Controller
{
    /**
     * お気に入り一覧（10件/ページ）
     *
     * @return View お気に入り一覧画面
     */
    public function index(): View
    {
        $books = auth()->user()->favoriteBooks()->latest()->paginate(10);

        return view('favorites.index', compact('books'));
    }

    /**
     * お気に入りのトグル（追加／解除）
     *
     * @param  Book  $book  対象の書籍
     * @return RedirectResponse 元の画面へのリダイレクト
     */
    public function toggle(Book $book): RedirectResponse
    {
        $result = auth()->user()->favoriteBooks()->toggle($book->id);

        $message = count($result['attached']) > 0
            ? 'お気に入りに追加しました。'
            : 'お気に入りを解除しました。';

        return back()->with('success', $message);
    }
}
