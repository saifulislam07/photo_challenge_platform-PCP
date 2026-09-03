<?php

declare(strict_types=1);

namespace App\Notifications\Member;

use App\Models\Exhibition;
use App\Notifications\MemberNotification;
use App\Support\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Whether an entry made it onto the wall.
 *
 * Only the good news is sent. That is a deliberate choice rather than an
 * oversight: an unsuccessful entry is not an event a photographer needs
 * emailed about, the gallery says who was chosen, and a platform that mails
 * people to say no is one they stop entering.
 */
class ExhibitionSelectionResult extends MemberNotification
{
    public function __construct(
        public readonly Exhibition $exhibition,
        public readonly ?string $caption = null,
    ) {}

    public function type(): string
    {
        return NotificationSettings::SELECTION_RESULT;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    public function payload(object $notifiable): array
    {
        return [
            'title' => __('Your work was selected'),
            'body' => __(':caption is on the wall for :title.', [
                'caption' => $this->caption ?? __('Your entry'),
                'title' => $this->exhibition->title,
            ]),
            'url' => route('exhibitions.gallery', $this->exhibition),
            'icon' => 'award',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your work was selected for :title', ['title' => $this->exhibition->title]))
            ->greeting(__('Congratulations.'))
            ->line(__('Your entry was chosen for :title and is now in the gallery.', [
                'title' => $this->exhibition->title,
            ]))
            ->action(__('See the gallery'), route('exhibitions.gallery', $this->exhibition))
            ->line(__('You can turn these off in your notification settings.'));
    }
}
