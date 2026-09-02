<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\Admin\MediaFolder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The Phase 1 profile fields: a free-text bio, and a profile photo the member
 * uploads themselves into the `avatar` media collection.
 */
class ProfilePhotoAndBioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('media-library.disk_name'));
    }

    public function test_a_member_can_write_a_bio()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'bio' => 'Street photographer, Dhaka.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('Street photographer, Dhaka.', $user->refresh()->bio);
    }

    public function test_a_bio_longer_than_the_limit_is_rejected()
    {
        $user = User::factory()->create(['bio' => 'original']);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'bio' => str_repeat('a', 1001),
            ])
            ->assertSessionHasErrors('bio');

        $this->assertSame('original', $user->refresh()->bio);
    }

    public function test_a_member_can_upload_a_profile_photo()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->image('me.jpg', 400, 400),
            ])
            ->assertSessionHasNoErrors();

        $media = $user->refresh()->getFirstMedia(User::AVATAR_COLLECTION);

        $this->assertNotNull($media);
        $this->assertSame('me.jpg', $media->file_name);
        $this->assertNotNull($user->avatarUrl());
    }

    /**
     * The collection is registered singleFile(), so a second upload replaces
     * the first rather than leaving two avatars and an ambiguous "current" one.
     */
    public function test_uploading_a_second_photo_replaces_the_first()
    {
        $user = User::factory()->create();

        foreach (['first.jpg', 'second.jpg'] as $name) {
            // A fresh instance per request, because that is what a second
            // request actually gets: the session re-resolves the user from the
            // database. Passing the same object twice would leave its `media`
            // relation loaded and stale from the previous upload, and the
            // single-file cleanup reads that relation -- so the test would
            // fail on a mechanism that works fine in a browser.
            $this->actingAs($user->fresh())->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->image($name, 400, 400),
            ])->assertSessionHasNoErrors();
        }

        $user->refresh();

        $this->assertCount(1, $user->getMedia(User::AVATAR_COLLECTION));
        $this->assertSame('second.jpg', $user->getFirstMedia(User::AVATAR_COLLECTION)?->file_name);
    }

    public function test_a_non_image_upload_is_rejected()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->create('payload.jpg', 16, 'application/pdf'),
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertCount(0, $user->refresh()->getMedia(User::AVATAR_COLLECTION));
    }

    /**
     * avatarUrl() prefers the member's own upload over an image an admin
     * picked out of the shared media library -- the person whose face it is
     * gets the last word.
     */
    public function test_the_members_own_photo_wins_over_an_admin_picked_library_image()
    {
        $user = User::factory()->create();

        $library = MediaFolder::default()
            ->addMedia(UploadedFile::fake()->image('picked.jpg', 400, 400))
            ->toMediaCollection();

        $user->update(['avatar_media_id' => $library->id]);

        $this->assertStringContainsString('picked', (string) $user->refresh()->avatarUrl());

        $user->addMedia(UploadedFile::fake()->image('mine.jpg', 400, 400))
            ->toMediaCollection(User::AVATAR_COLLECTION);

        $this->assertStringContainsString('mine', (string) $user->refresh()->avatarUrl());
    }
}
