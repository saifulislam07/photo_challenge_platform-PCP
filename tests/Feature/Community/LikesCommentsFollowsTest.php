<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Models\Comment;
use App\Models\ExhibitionSubmission;
use App\Models\Like;
use App\Models\PhotoUpload;
use App\Models\User;
use App\Services\CommunityService;
use App\Support\Admin\LevelSettings;
use App\Support\Admin\SettingsManager;
use Database\Seeders\Admin\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Likes, comments, follows and levels.
 */
class LikesCommentsFollowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('community-like');
        RateLimiter::clear('community-comment');
    }

    // -- likes ---------------------------------------------------------------

    public function test_a_member_can_like_and_unlike_a_photo()
    {
        $upload = PhotoUpload::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('community.like', ['photo', $upload->id]));
        $this->assertTrue($upload->refresh()->isLikedBy($user));

        $this->actingAs($user)->post(route('community.like', ['photo', $upload->id]));
        $this->assertFalse($upload->refresh()->isLikedBy($user));
    }

    public function test_exhibition_entries_can_be_liked_too()
    {
        $submission = ExhibitionSubmission::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('community.like', ['submission', $submission->id]));

        $this->assertTrue($submission->refresh()->isLikedBy($user));
    }

    /**
     * A double-tapped button is the same as one tap, not a miscount.
     */
    public function test_liking_twice_at_once_records_one_like()
    {
        $upload = PhotoUpload::factory()->create();
        $user = User::factory()->create();

        $this->app->make(CommunityService::class)->toggleLike($user, $upload);
        Like::query()->firstOrCreate([
            'user_id' => $user->id,
            'likeable_type' => $upload->getMorphClass(),
            'likeable_id' => $upload->id,
        ]);

        $this->assertSame(1, $upload->likes()->count());
    }

    public function test_a_guest_cannot_like()
    {
        $upload = PhotoUpload::factory()->create();

        $this->post(route('community.like', ['photo', $upload->id]))
            ->assertRedirect(route('login'));

        $this->assertSame(0, Like::query()->count());
    }

    /**
     * The type comes straight off the URL, so it is matched against an
     * allow-list rather than resolved as a class name.
     */
    public function test_an_unknown_type_is_rejected()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/community/like/user/1')
            ->assertNotFound();
    }

    // -- comments ------------------------------------------------------------

    public function test_a_member_can_comment_on_a_photo()
    {
        $upload = PhotoUpload::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('community.comment', ['photo', $upload->id]), ['body' => 'Lovely light.'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Lovely light.', $upload->comments()->first()?->body);
    }

    public function test_an_empty_comment_is_rejected()
    {
        $upload = PhotoUpload::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('community.comment', ['photo', $upload->id]), ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, Comment::query()->count());
    }

    /**
     * This is the endpoint spam arrives through, and nobody writes six
     * considered sentences in a minute.
     */
    public function test_commenting_is_rate_limited()
    {
        $upload = PhotoUpload::factory()->create();
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)
                ->post(route('community.comment', ['photo', $upload->id]), ['body' => "Comment {$i}"])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($user)
            ->post(route('community.comment', ['photo', $upload->id]), ['body' => 'One too many'])
            ->assertStatus(429);

        $this->assertSame(5, Comment::query()->count());
    }

    public function test_a_member_can_delete_their_own_comment()
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->for($user)->create();

        $this->actingAs($user)
            ->delete(route('community.comment.destroy', $comment))
            ->assertSessionHasNoErrors();

        $this->assertNull($comment->fresh());
    }

    /**
     * 404 rather than 403: whether a given comment id exists is not something
     * a stranger should be able to probe for.
     */
    public function test_a_member_cannot_delete_somebody_elses_comment()
    {
        $comment = Comment::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('community.comment.destroy', $comment))
            ->assertNotFound();

        $this->assertNotNull($comment->fresh());
    }

    public function test_a_moderator_can_delete_any_comment()
    {
        $this->seed(RolePermissionSeeder::class);

        $comment = Comment::factory()->create();
        $moderator = User::factory()->create();
        $moderator->assignRole(RolePermissionSeeder::ROLE_ADMIN);

        $this->actingAs($moderator)
            ->delete(route('community.comment.destroy', $comment))
            ->assertSessionHasNoErrors();

        $this->assertNull($comment->fresh());
    }

    // -- follows -------------------------------------------------------------

    public function test_a_member_can_follow_and_unfollow()
    {
        $follower = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($follower)->post(route('community.follow', $target));
        $this->assertTrue($follower->refresh()->isFollowing($target));
        $this->assertSame(1, $target->followers()->count());

        $this->actingAs($follower)->post(route('community.follow', $target));
        $this->assertFalse($follower->refresh()->isFollowing($target));
    }

    /**
     * Not merely pointless: a self-follow would put a member in their own feed
     * and inflate their own follower count.
     */
    public function test_a_member_cannot_follow_themselves()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('community.follow', $user))
            ->assertSessionHasErrors('community');

        $this->assertSame(0, $user->refresh()->following()->count());
    }

    public function test_following_is_one_directional()
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->actingAs($a)->post(route('community.follow', $b));

        $this->assertTrue($a->refresh()->isFollowing($b));
        $this->assertFalse($b->refresh()->isFollowing($a));
    }

    // -- levels --------------------------------------------------------------

    public function test_everybody_starts_at_beginner()
    {
        $this->assertSame('Beginner', LevelSettings::for(0)['name']);
        $this->assertSame('Beginner', LevelSettings::for(99)['name']);
    }

    public function test_levels_open_at_their_thresholds()
    {
        $this->assertSame('Amateur', LevelSettings::for(100)['name']);
        $this->assertSame('Pro', LevelSettings::for(500)['name']);
        $this->assertSame('Master', LevelSettings::for(2000)['name']);
        $this->assertSame('Master', LevelSettings::for(999999)['name']);
    }

    public function test_a_level_reports_how_far_the_next_one_is()
    {
        $level = LevelSettings::for(80);

        $this->assertSame('Amateur', $level['next']);
        $this->assertSame(20, $level['points_to_next']);
    }

    public function test_the_top_level_has_nothing_beyond_it()
    {
        $level = LevelSettings::for(5000);

        $this->assertNull($level['next']);
        $this->assertNull($level['points_to_next']);
    }

    /**
     * Levels are derived, never stored -- so retuning the thresholds moves
     * everybody at once, which is the intended behaviour.
     */
    public function test_changing_a_threshold_moves_members_immediately()
    {
        $this->assertSame('Beginner', LevelSettings::for(50)['name']);

        $this->app->make(SettingsManager::class)
            ->saveGroup('community', ['level_amateur_at' => 10], ['level_amateur_at' => 'integer']);

        $this->assertSame('Amateur', LevelSettings::for(50)['name']);
    }
}
