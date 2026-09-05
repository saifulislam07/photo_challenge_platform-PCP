<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\PhotoUpload;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Support\SanitisedUpload;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * What survives an upload, and what does not.
 *
 * Validation proves a file *is* an image by reading its content. It does not
 * prove the file contains *only* an image — a genuine JPEG can carry anything
 * after its end marker. These cover the re-encode that discards it.
 */
class UploadSanitisingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('media-library.disk_name'));
        RateLimiter::clear('photo-upload');
    }

    /**
     * A real JPEG with a payload appended after its end marker. This is the
     * shape of the attack: every content-based check passes, because the file
     * genuinely is an image right up to the point where it stops being one.
     */
    private function pollutedImage(): UploadedFile
    {
        $file = UploadedFile::fake()->image('holiday.jpg', 1200, 900);
        $path = $file->getRealPath();

        file_put_contents($path, '<?php echo "payload"; ?>', FILE_APPEND);

        return $file;
    }

    public function test_the_fixture_really_does_carry_a_payload()
    {
        // Held in a variable: the fake file deletes its temporary path when
        // the object is collected, so reading through the call expression
        // races the destructor.
        $file = $this->pollutedImage();

        // Without this the next test could pass by testing nothing.
        $this->assertStringContainsString(
            'payload',
            (string) file_get_contents($file->getRealPath()),
        );
    }

    public function test_re_encoding_discards_everything_that_is_not_pixels()
    {
        $clean = SanitisedUpload::from($this->pollutedImage());

        $this->assertStringNotContainsString(
            'payload',
            (string) file_get_contents($clean->getRealPath()),
        );
    }

    public function test_the_stored_original_is_the_re_encoded_file()
    {
        UploadCalendar::factory()->create();

        $user = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        $this->actingAs($user)
            ->post(route('challenge.store'), ['photo' => $this->pollutedImage()])
            ->assertSessionHasNoErrors();

        $media = PhotoUpload::query()->firstOrFail()->getFirstMedia(PhotoUpload::PHOTO_COLLECTION);

        $this->assertNotNull($media);
        $this->assertStringNotContainsString(
            'payload',
            (string) Storage::disk($media->disk)->get($media->getPathRelativeToRoot()),
        );
    }

    /**
     * A photograph off a phone carries the coordinates it was taken at.
     * Publishing that tells the internet where a member lives, and nobody
     * submitting to a challenge consented to it.
     */
    public function test_metadata_does_not_survive()
    {
        $file = UploadedFile::fake()->image('holiday.jpg', 1200, 900);

        $clean = SanitisedUpload::from($file);
        $contents = (string) file_get_contents($clean->getRealPath());

        $this->assertStringNotContainsString('GPSLatitude', $contents);
        $this->assertStringNotContainsString('exif', strtolower($contents));
    }

    // -- it must not damage the photograph -----------------------------------

    public function test_a_photograph_within_the_limit_keeps_its_dimensions()
    {
        $clean = SanitisedUpload::from(UploadedFile::fake()->image('shot.jpg', 1600, 1200));

        [$width, $height] = getimagesize($clean->getRealPath());

        $this->assertSame(1600, $width);
        $this->assertSame(1200, $height);
    }

    /**
     * Fit::Max never enlarges: a small photograph stays its own size rather
     * than being upscaled into something blurrier than it started.
     */
    public function test_a_small_photograph_is_not_enlarged()
    {
        $clean = SanitisedUpload::from(UploadedFile::fake()->image('small.jpg', 900, 900));

        [$width] = getimagesize($clean->getRealPath());

        $this->assertSame(900, $width);
    }

    public function test_an_enormous_photograph_is_brought_down()
    {
        $clean = SanitisedUpload::from(UploadedFile::fake()->image('huge.jpg', 8000, 6000));

        [$width, $height] = getimagesize($clean->getRealPath());

        $this->assertLessThanOrEqual(4000, $width);
        $this->assertLessThanOrEqual(4000, $height);

        // The aspect ratio survives -- a resize that cropped would be silently
        // recomposing somebody's photograph.
        $this->assertEqualsWithDelta(8000 / 6000, $width / $height, 0.01);
    }

    // -- the type comes from the content, not the name -----------------------

    public function test_the_extension_follows_the_detected_type()
    {
        $png = SanitisedUpload::from(UploadedFile::fake()->image('shot.png', 1000, 1000));

        $this->assertSame('image/png', $png->getMimeType());
        $this->assertStringEndsWith('.png', $png->getClientOriginalName());
    }

    /**
     * The supplied name is attacker-controlled; the content is not.
     */
    public function test_a_hostile_filename_cannot_survive()
    {
        $file = UploadedFile::fake()->image('../../../etc/passwd.jpg', 1000, 1000);

        $name = SanitisedUpload::from($file)->getClientOriginalName();

        $this->assertStringNotContainsString('..', $name);
        $this->assertStringNotContainsString('/', $name);
        $this->assertStringEndsWith('.jpg', $name);
    }
}
