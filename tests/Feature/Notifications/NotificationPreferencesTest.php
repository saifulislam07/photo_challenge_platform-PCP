<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\Exhibition;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Notifications\Member\DailyUploadReminder;
use App\Notifications\Member\ExhibitionOpened;
use App\Support\NotificationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The settings page, and whether it actually controls delivery.
 *
 * A preferences screen that does not is worse than none at all: it tells
 * somebody they have turned something off while it keeps arriving.
 */
class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
    }

    // -- defaults ------------------------------------------------------------

    public function test_everything_is_on_for_a_member_who_has_never_saved()
    {
        $member = $this->member();

        $this->assertNull($member->notification_preferences);
        $this->assertTrue($member->wantsNotification(NotificationSettings::DAILY_REMINDER, 'mail'));
        $this->assertTrue($member->wantsNotification(NotificationSettings::SELECTION_RESULT, 'database'));
    }

    /**
     * The failure mode that turns a notification system into one nobody
     * trusts: a type added after somebody saved their settings being silently
     * off for every existing member.
     */
    public function test_a_type_missing_from_stored_preferences_resolves_to_on()
    {
        $member = $this->member();
        $member->forceFill([
            'notification_preferences' => [
                NotificationSettings::DAILY_REMINDER => ['mail' => false, 'database' => false],
            ],
        ])->save();

        $this->assertFalse($member->wantsNotification(NotificationSettings::DAILY_REMINDER, 'mail'));
        $this->assertTrue($member->wantsNotification(NotificationSettings::SELECTION_RESULT, 'mail'));
    }

    /**
     * The registry is the ceiling: a member may switch a channel off, never on
     * for a type that does not send on it.
     */
    public function test_a_channel_a_type_does_not_offer_is_never_wanted()
    {
        $this->assertFalse(
            $this->member()->wantsNotification(NotificationSettings::POINTS_UPDATED, 'mail'),
        );
    }

    // -- delivery actually honours them --------------------------------------

    public function test_switching_a_type_off_stops_it_arriving()
    {
        Notification::fake();
        UploadCalendar::factory()->create();

        $member = $this->member();
        $member->forceFill([
            'notification_preferences' => [
                NotificationSettings::DAILY_REMINDER => ['mail' => false, 'database' => false],
            ],
        ])->save();

        $this->artisan('notifications:daily-reminder')->assertSuccessful();

        Notification::assertNotSentTo($member, DailyUploadReminder::class);
    }

    public function test_switching_one_channel_off_leaves_the_other_working()
    {
        UploadCalendar::factory()->create();

        $member = $this->member();
        $member->forceFill([
            'notification_preferences' => [
                NotificationSettings::DAILY_REMINDER => ['mail' => false, 'database' => true],
            ],
        ])->save();

        $this->assertSame(
            ['database'],
            $member->notificationChannels(NotificationSettings::DAILY_REMINDER),
        );
    }

    // -- the page ------------------------------------------------------------

    public function test_a_guest_cannot_reach_the_settings_page()
    {
        $this->get(route('notification-preferences.edit'))->assertRedirect(route('login'));
    }

    public function test_the_page_renders_every_registered_type()
    {
        $this->actingAs($this->member())
            ->get(route('notification-preferences.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/Notifications')
                ->has('types', count(NotificationSettings::types()))
                ->where('preferences.'.NotificationSettings::DAILY_REMINDER.'.mail', true));
    }

    public function test_saving_stores_the_choices()
    {
        $member = $this->member();

        $this->actingAs($member)
            ->patch(route('notification-preferences.update'), [
                'preferences' => [
                    NotificationSettings::DAILY_REMINDER => ['mail' => false, 'database' => true],
                ],
            ])
            ->assertSessionHasNoErrors();

        $member->refresh();

        $this->assertFalse($member->wantsNotification(NotificationSettings::DAILY_REMINDER, 'mail'));
        $this->assertTrue($member->wantsNotification(NotificationSettings::DAILY_REMINDER, 'database'));
    }

    /**
     * An unticked checkbox is absent from the payload rather than false, so a
     * missing key has to mean off -- otherwise nothing could ever be switched
     * off at all.
     */
    public function test_an_absent_key_means_off()
    {
        $member = $this->member();

        $this->actingAs($member)
            ->patch(route('notification-preferences.update'), ['preferences' => []])
            ->assertSessionHasNoErrors();

        $this->assertFalse(
            $member->refresh()->wantsNotification(NotificationSettings::DAILY_REMINDER, 'mail'),
        );
    }

    /**
     * The payload is the member's, and a type or channel that does not exist
     * must not end up persisted as if it did.
     */
    public function test_unknown_types_and_channels_are_discarded()
    {
        $member = $this->member();

        $this->actingAs($member)
            ->patch(route('notification-preferences.update'), [
                'preferences' => [
                    'not_a_real_type' => ['mail' => true],
                    // 'mail' is not among this type's channels.
                    NotificationSettings::POINTS_UPDATED => ['mail' => true, 'database' => true],
                ],
            ])
            ->assertSessionHasNoErrors();

        $stored = $member->refresh()->notification_preferences ?? [];

        $this->assertArrayNotHasKey('not_a_real_type', $stored);
        $this->assertArrayNotHasKey('mail', $stored[NotificationSettings::POINTS_UPDATED]);
    }

    public function test_a_member_cannot_save_another_members_preferences()
    {
        $member = $this->member();
        $other = $this->member();

        $this->actingAs($member)
            ->patch(route('notification-preferences.update'), [
                'preferences' => [
                    NotificationSettings::DAILY_REMINDER => ['mail' => false, 'database' => false],
                ],
            ]);

        // The controller writes to the authenticated user and nothing else --
        // there is no id in the payload to redirect it with.
        $this->assertNull($other->refresh()->notification_preferences);
    }

    // -- the registry --------------------------------------------------------

    public function test_every_registered_type_offers_at_least_one_channel()
    {
        foreach (NotificationSettings::types() as $type => $definition) {
            $this->assertNotEmpty($definition['channels'], $type);
        }
    }

    public function test_defaults_cover_every_type_and_channel()
    {
        $defaults = NotificationSettings::defaults();

        foreach (NotificationSettings::types() as $type => $definition) {
            foreach ($definition['channels'] as $channel) {
                $this->assertTrue($defaults[$type][$channel], "{$type}.{$channel}");
            }
        }
    }

    public function test_an_unknown_type_has_no_channels()
    {
        $this->assertSame([], NotificationSettings::channelsFor('not_a_real_type'));
        $this->assertFalse(NotificationSettings::exists('not_a_real_type'));
    }

    // -- the exhibition notification still needs a subject -------------------

    public function test_the_registry_and_the_notifications_agree()
    {
        $exhibition = Exhibition::factory()->create();

        $this->assertSame(
            ['mail', 'database'],
            NotificationSettings::channelsFor(
                (new ExhibitionOpened($exhibition))->type(),
            ),
        );
    }
}
