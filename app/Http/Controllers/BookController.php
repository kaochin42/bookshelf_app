<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookController extends Controller
{
    /**
     * 書籍一覧（検索・ジャンル絞り込み・並び替え・10件/ページ）
     *
     * @param  Request  $request  keyword・genre・sort を含むクエリ
     * @return View 書籍一覧画面
     */
    public function index(Request $request): View
    {
        $keyword = $request->query('keyword');
        $genreId = $request->query('genre');

        $query = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->when(filled($keyword), function ($query) use ($keyword) {
                $query->where(function ($query) use ($keyword) {
                    $query->where('title', 'like', "%{$keyword}%")
                        ->orWhere('author', 'like', "%{$keyword}%");
                });
            })
            ->when(filled($genreId), function ($query) use ($genreId) {
                $query->whereHas('genres', fn ($query) => $query->where('genres.id', $genreId));
            });

        $query = match ($request->query('sort')) {
            'oldest' => $query->oldest()->oldest('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            'rating' => $query->orderByDesc('reviews_avg_rating')->orderByDesc('id'),
            default => $query->latest()->latest('id'),
        };

        $books = $query->paginate(10)->withQueryString();
        $genres = Genre::all();

        return view('books.index', compact('books', 'genres'));
    }

    /**
     * 書籍登録画面（認証必須）
     *
     * @return View 書籍登録画面
     */
    public function create(): View
    {
        $genres = Genre::all();

        return view('books.create', compact('genres'));
    }

    /**
     * 書籍登録（認証必須）
     *
     * @param  BookRequest  $request  検証済みの書籍情報とジャンル
     * @return RedirectResponse 書籍詳細へのリダイレクト
     */
    public function store(BookRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // 書籍の保存とジャンルの紐付けは、両方成功するか両方取り消すかの1セット
        $book = DB::transaction(function () use ($validated): Book {
            $book = Book::create([
                'title' => $validated['title'],
                'author' => $validated['author'],
                'isbn' => $validated['isbn'],
                'published_date' => $validated['published_date'] ?? null,
                'description' => $validated['description'] ?? null,
                'image_url' => $validated['image_url'] ?? null,
                'user_id' => auth()->id(),
            ]);

            $book->genres()->sync($validated['genres']);

            return $book;
        });

        return redirect()->route('books.show', $book)->with('success', '書籍を登録しました。');
    }

    /**
     * 書籍詳細（公開）
     *
     * @param  Book  $book  表示する書籍
     * @return View 書籍詳細画面
     */
    public function show(Book $book): View
    {
        $book->load(['genres', 'reviews.user', 'reviews.likedByUsers']);

        return view('books.show', compact('book'));
    }

    /**
     * 書籍編集画面（作成者のみ）
     *
     * @param  Book  $book  編集対象の書籍
     * @return View 書籍編集画面
     */
    public function edit(Book $book): View
    {
        $this->authorize('update', $book);

        $genres = Genre::all();
        $book->load('genres');

        return view('books.edit', compact('book', 'genres'));
    }

    /**
     * 書籍更新（作成者のみ）
     *
     * @param  BookRequest  $request  検証済みの書籍情報とジャンル
     * @param  Book  $book  更新対象の書籍
     * @return RedirectResponse 書籍詳細へのリダイレクト
     */
    public function update(BookRequest $request, Book $book): RedirectResponse
    {
        $this->authorize('update', $book);

        $validated = $request->validated();

        DB::transaction(function () use ($book, $validated): void {
            $book->update([
                'title' => $validated['title'],
                'author' => $validated['author'],
                'isbn' => $validated['isbn'],
                'published_date' => $validated['published_date'] ?? null,
                'description' => $validated['description'] ?? null,
                'image_url' => $validated['image_url'] ?? null,
            ]);

            $book->genres()->sync($validated['genres']);
        });

        return redirect()->route('books.show', $book)->with('success', '書籍情報を更新しました。');
    }

    /**
     * 書籍削除（作成者のみ）。関連データはcascadeで削除される
     *
     * @param  Book  $book  削除対象の書籍
     * @return RedirectResponse 書籍一覧へのリダイレクト
     */
    public function destroy(Book $book): RedirectResponse
    {
        $this->authorize('delete', $book);

        $book->delete();

        return redirect()->route('books.index')->with('success', '書籍を削除しました。');
    }
}
