<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\RedirectResponse;

class ReviewLikeController extends Controller
{
    /**
     * いいねのトグル（追加／解除）
     *
     * @param  Review  $review  いいね対象のレビュー
     * @return RedirectResponse 元の画面へのリダイレクト
     */
    public function toggle(Review $review): RedirectResponse
    {
        $result = auth()->user()->likedReviews()->toggle($review->id);

        $message = count($result['attached']) > 0
            ? 'いいねしました。'
            : 'いいねを取り消しました。';

        return back()->with('success', $message);
    }
}
