<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;

/**
 * Re-encodes an uploaded image before anything stores it.
 *
 * Validation checks that a file *is* an image by reading its content. That is
 * necessary and not sufficient: a genuine JPEG can carry anything after its
 * end marker, and a browser that content-sniffs the file — or a PHP handler
 * misconfigured to execute it — runs whatever is there. The only reliable
 * answer is to decode the pixels and write a new file from them, which
 * discards everything that was not pixels.
 *
 * It also drops EXIF, which matters here for a second reason. A photograph off
 * a phone carries the GPS coordinates it was taken at. Publishing that with
 * somebody's daily upload tells the internet where they live, and no
 * photographer submitting to a challenge has consented to it.
 *
 * The conversions media-library generates were already re-encoded. The
 * *original* was not, and `photoUrl()` falls back to it whenever a conversion
 * has not been generated — so the original is served, and it has to be clean.
 */
final class SanitisedUpload
{
    /**
     * The longest edge an original is kept at.
     *
     * Generous: this is the archival copy, and a judge looking closely at a
     * submission should see detail. It exists to stop a 12,000px file being
     * stored and then decoded on every conversion.
     */
    private const MAX_EDGE = 4000;

    /** Re-encode quality for the stored original. */
    private const QUALITY = 90;

    /**
     * A new UploadedFile containing only the decoded pixels.
     *
     * The caller passes the result to media-library exactly as it would have
     * passed the original, so nothing downstream changes.
     */
    public static function from(UploadedFile $file): UploadedFile
    {
        $temporary = tempnam(sys_get_temp_dir(), 'sanitised-');

        if ($temporary === false) {
            throw new RuntimeException('Could not create a temporary file for the upload.');
        }

        // Written with the original's extension so the driver picks the right
        // encoder, and so the stored file keeps a sensible name.
        $extension = self::extensionFor($file);
        $target = $temporary.'.'.$extension;

        @unlink($temporary);

        Image::load($file->getRealPath())
            // Fit::Max never enlarges: a 900px photograph stays 900px rather
            // than being upscaled into something blurrier than it started.
            ->fit(Fit::Max, self::MAX_EDGE, self::MAX_EDGE)
            ->quality(self::QUALITY)
            ->save($target);

        // test: true marks the file as not-really-uploaded, which is what lets
        // move() work on a path PHP did not receive through an upload. Without
        // it media-library's move is refused.
        return new UploadedFile(
            path: $target,
            originalName: self::nameFor($file, $extension),
            mimeType: self::mimeFor($extension),
            test: true,
        );
    }

    /**
     * Normalised, and from the detected type rather than the supplied name --
     * the name is attacker-controlled and the content is not.
     */
    private static function extensionFor(UploadedFile $file): string
    {
        return match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }

    private static function mimeFor(string $extension): string
    {
        return match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    /**
     * The member's own filename, kept for recognisability but stripped of any
     * path and re-extensioned to match what was actually written.
     */
    private static function nameFor(UploadedFile $file, string $extension): string
    {
        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $base) ?: 'photo';

        return trim($base, '-').'.'.$extension;
    }
}
