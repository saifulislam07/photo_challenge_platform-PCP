<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\PointsLogEntry;
use App\Models\User;
use App\Notifications\Member\PointsUpdated;
use App\Support\NotificationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The in-app inbox: the list, the bell, and what marks something read.
 */
class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
    }

    /**
     * Writes a real database notification for a member.
     */
    private function notify(User $member, int $points = 50): void
    {
        $member->notifyNow(new PointsUpdated(
            PointsLogEntry::factory()->for($member)->worth($points)->create(),
        ));
    }

    public function test_a_guest_cannot_reach_the_inbox()
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_it_lists_the_members_notifications()
    {
        $member = $this->member();
        $this->notify($member);

        $this->actingAs($member)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Notifications')
                ->has('notifications.data', 1)
                ->where('notifications.data.0.read', false));
    }

    public function test_it_never_shows_another_members_notifications()
    {
        $this->notify($this->member());

        $this->actingAs($this->member())
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('notifications.data', 0));
    }

    /**
     * An inbox that empties itself the moment you glance at it loses things.
     */
    public function test_reading_the_list_marks_nothing_read()
    {
        $member = $this->member();
        $this->notify($member);

        $this->actingAs($member)->get(route('notifications.index'))->assertOk();

        $this->assertSame(1, $member->unreadNotifications()->count());
    }

    public function test_a_member_can_mark_one_read()
    {
        $member = $this->member();
        $this->notify($member);
        $id = $member->notifications()->firstOrFail()->id;

        $this->actingAs($member)
            ->from(route('notifications.index'))
            ->post(route('notifications.read', $id))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(0, $member->unreadNotifications()->count());
    }

    /**
     * Scoped to the member's own relation, so a guessed id belonging to
     * somebody else is a 404 rather than a way into their inbox.
     */
    public function test_a_member_cannot_mark_somebody_elses_notification_read()
    {
        $owner = $this->member();
        $this->notify($owner);
        $id = $owner->notifications()->firstOrFail()->id;

        $this->actingAs($this->member())
            ->post(route('notifications.read', $id))
            ->assertNotFound();

        $this->assertSame(1, $owner->unreadNotifications()->count());
    }

    public function test_a_member_can_mark_everything_read()
    {
        $member = $this->member();
        $this->notify($member, 50);
        $this->notify($member, 60);

        $this->actingAs($member)
            ->from(route('notifications.index'))
            ->post(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(0, $member->unreadNotifications()->count());
    }

    public function test_mark_all_read_does_not_touch_anybody_else()
    {
        $member = $this->member();
        $other = $this->member();
        $this->notify($member);
        $this->notify($other);

        $this->actingAs($member)
            ->from(route('notifications.index'))
            ->post(route('notifications.read-all'));

        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    // -- filtering -----------------------------------------------------------

    public function test_it_filters_by_type()
    {
        $member = $this->member();
        $this->notify($member);

        $this->actingAs($member)
            ->get(route('notifications.index', ['type' => NotificationSettings::POINTS_UPDATED]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('notifications.data', 1)
                ->where('filter', NotificationSettings::POINTS_UPDATED));

        $this->actingAs($member)
            ->get(route('notifications.index', ['type' => NotificationSettings::RANK_CHANGED]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('notifications.data', 0));
    }

    /**
     * The filter comes off the query string, so an unregistered value is
     * dropped rather than passed into a `data->type` comparison.
     */
    public function test_an_unknown_filter_is_ignored_rather_than_applied()
    {
        $member = $this->member();
        $this->notify($member);

        $this->actingAs($member)
            ->get(route('notifications.index', ['type' => 'not_a_real_type']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filter', null)
                ->has('notifications.data', 1));
    }

    // -- the bell ------------------------------------------------------------

    public function test_the_shared_props_carry_the_unread_count()
    {
        $member = $this->member();
        $this->notify($member, 50);
        $this->notify($member, 60);

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('notifications.unread', 2)
                ->has('notifications.recent', 2));
    }

    /**
     * A bell with nothing behind it is a button that lies, so the prop is null
     * and the component renders nothing.
     */
    public function test_a_visitor_gets_no_bell()
    {
        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('notifications', null));
    }

    public function test_the_bell_preview_is_capped()
    {
        $member = $this->member();

        foreach (range(1, 12) as $n) {
            $this->notify($member, $n * 10);
        }

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('notifications.unread', 12)
                ->has('notifications.recent', 10));
    }
}
