<?php

declare(strict_types=1);

namespace App\Notifications\Member;

use App\Models\Exhibition;
use App\Notifications\MemberNotification;
use App\Support\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A new exhibition has opened for submissions.
 *
 * Carries the id rather than the model: a queued notification serialises its
 * constructor arguments, and Laravel's SerializesModels would re-query anyway.
 * Storing the fields it needs means the in-app row still reads correctly after
 * the exhibition is renamed, which is what somebody opening a week-old
 * notification expects.
 */
class ExhibitionOpened extends MemberNotification
{
    public function __construct(public readonly Exhibition $exhibition) {}

    public function type(): string
    {
        return NotificationSettings::EXHIBITION_OPENED;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    public function payload(object $notifiable): array
    {
        return [
            'title' => __('New exhibition: :title', ['title' => $this->exhibition->title]),
            'body' => $this->exhibition->theme,
            'url' => route('exhibitions.show', $this->exhibition),
            'icon' => 'frame',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New exhibition: :title', ['title' => $this->exhibition->title]))
            ->greeting(__('A new theme is open.'))
            ->line($this->exhibition->theme)
            ->line(__('Submissions close on :date.', [
                'date' => $this->exhibition->submission_end_at->toFormattedDayDateString(),
            ]))
            ->action(__('Read the brief'), route('exhibitions.show', $this->exhibition))
            ->line(__('You can turn these off in your notification settings.'));
    }
}
