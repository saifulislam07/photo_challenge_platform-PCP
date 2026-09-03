<?php

declare(strict_types=1);

namespace App\Notifications\Member;

use App\Models\Exhibition;
use App\Notifications\MemberNotification;
use App\Support\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Submissions close tomorrow.
 *
 * Sent only to members with an unsubmitted draft in the exhibition -- see
 * notifications:exhibition-closing. Warning everybody would make it an
 * advertisement, and the point of a deadline warning is that it is addressed
 * to somebody who has something to lose by missing it.
 */
class ExhibitionClosingSoon extends MemberNotification
{
    public function __construct(
        public readonly Exhibition $exhibition,
        public readonly int $drafts,
    ) {}

    public function type(): string
    {
        return NotificationSettings::EXHIBITION_CLOSING;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    public function payload(object $notifiable): array
    {
        return [
            'title' => __(':title closes tomorrow', ['title' => $this->exhibition->title]),
            'body' => trans_choice(
                '{1} You have one entry still in draft.|[2,*] You have :count entries still in draft.',
                $this->drafts,
                ['count' => $this->drafts],
            ),
            'url' => route('exhibitions.show', $this->exhibition),
            'icon' => 'clock',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':title closes tomorrow', ['title' => $this->exhibition->title]))
            ->greeting(__('One more day.'))
            ->line(trans_choice(
                '{1} You have one entry still in draft — a draft is not an entry until you submit it.'
                    .'|[2,*] You have :count entries still in draft — a draft is not an entry until you submit it.',
                $this->drafts,
                ['count' => $this->drafts],
            ))
            ->action(__('Finish your entry'), route('exhibitions.show', $this->exhibition))
            ->line(__('You can turn these off in your notification settings.'));
    }
}
