<?php

namespace Database\Factories;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<ReadingPlan>
 */
class ReadingPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'target_date' => Carbon::today()->addDays(7),
            'status' => ReadingPlanStatus::InProgress,
            'completed_at' => null,
        ];
    }

    // 完了済みの計画
    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => ReadingPlanStatus::Completed,
            'completed_at' => Carbon::today(),
        ]);
    }

    // 期限切れの計画（期日は昨日）
    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => ReadingPlanStatus::Expired,
            'target_date' => Carbon::today()->subDay(),
        ]);
    }
}
