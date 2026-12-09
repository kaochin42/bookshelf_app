<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BookIndexRequest;
use App\Http\Requests\Api\V1\BookStoreRequest;
use App\Http\Requests\Api\V1\BookUpdateRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class BookController extends Controller
{
    /**
     * 書籍一覧を取得する（キーワード・ジャンル絞り込み、ページネーション対応）
     *
     * @param  BookIndexRequest  $request  検証済みの検索パラメータ
     * @return AnonymousResourceCollection 書籍のリソースコレクション
     */
    public function index(BookIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $books = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when($validated['keyword'] ?? null, function ($query, $keyword) {
                // title / author の部分一致（OR 条件はまとめて括る）
                $query->where(function ($query) use ($keyword) {
                    $query->where('title', 'like', "%{$keyword}%")
                        ->orWhere('author', 'like', "%{$keyword}%");
                });
            })
            ->when($validated['genre_id'] ?? null, function ($query, $genreId) {
                $query->whereHas('genres', fn ($query) => $query->where('genres.id', $genreId));
            })
            ->latest()
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20)
            ->withQueryString();

        return BookResource::collection($books);
    }

    /**
     * 書籍を登録する（登録者はトークンのユーザー）
     *
     * @param  BookStoreRequest  $request  検証済みの書籍情報とジャンル
     * @return JsonResponse 登録した書籍（201）
     */
    public function store(BookStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // 書籍の保存とジャンルの紐付けは、両方成功するか両方取り消すかの1セット
        $book = DB::transaction(function () use ($request, $validated): Book {
            $book = $request->user()->books()->create(collect($validated)->except('genres')->all());
            $book->genres()->sync($validated['genres']);

            return $book;
        });

        $book->load('genres')->loadAvg('reviews', 'rating')->loadCount('reviews');

        return (new BookResource($book))->response()->setStatusCode(201);
    }

    /**
     * 書籍詳細を取得する
     *
     * @param  Book  $book  取得する書籍
     * @return BookResource ジャンル・レビュー付きの書籍
     */
    public function show(Book $book): BookResource
    {
        $book->load(['genres', 'reviews.user'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');

        return new BookResource($book);
    }

    /**
     * 書籍を更新する（所有者のみ）
     *
     * @param  BookUpdateRequest  $request  検証済みの書籍情報とジャンル
     * @param  Book  $book  更新対象の書籍
     * @return BookResource 更新後の書籍
     */
    public function update(BookUpdateRequest $request, Book $book): BookResource
    {
        $this->authorize('update', $book);

        $validated = $request->validated();

        DB::transaction(function () use ($book, $validated): void {
            $book->update(collect($validated)->except('genres')->all());
            $book->genres()->sync($validated['genres']);
        });

        $book->load('genres')->loadAvg('reviews', 'rating')->loadCount('reviews');

        return new BookResource($book);
    }

    /**
     * 書籍を削除する（所有者のみ。関連データはcascadeで削除）
     *
     * @param  Book  $book  削除対象の書籍
     * @return Response 204 No Content
     */
    public function destroy(Book $book): Response
    {
        $this->authorize('delete', $book);

        $book->delete();

        return response()->noContent();
    }
}
