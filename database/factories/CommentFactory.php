<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Comment;
use App\Models\PhotoUpload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    protected $model = Comment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'commentable_type' => (new PhotoUpload)->getMorphClass(),
            'commentable_id' => PhotoUpload::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
