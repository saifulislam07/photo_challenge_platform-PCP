<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The share preview for one page.
 *
 * These have to be rendered by the server, in the root Blade layout, not by
 * Vue. Facebook, WhatsApp, Slack and the rest fetch the HTML and read it
 * without running any JavaScript -- an Inertia page that sets its tags after
 * mounting shares as a blank card, and there is no way to tell from a browser
 * that it has happened.
 *
 * So a controller builds one of these, hands it to Inertia as a prop, and
 * app.blade.php prints it into <head> before the app boots.
 */
final readonly class OpenGraph
{
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $image = null,
        public string $type = 'website',
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            // Trimmed to what the crawlers actually show. A description cut
            // mid-word by somebody else's renderer looks worse than one that
            // ends deliberately.
            'description' => $this->description === null
                ? null
                : mb_strimwidth($this->plainText($this->description), 0, 200, '…'),
            'image' => $this->image,
            'type' => $this->type,
            'url' => url()->current(),
            'site_name' => (string) config('app.name'),
        ];
    }

    /**
     * Rich text from the admin's editor arrives as HTML; a share card wants a
     * sentence.
     */
    private function plainText(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags($value)) ?? '');
    }
}
