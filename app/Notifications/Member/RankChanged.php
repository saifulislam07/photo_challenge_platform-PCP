<?php

declare(strict_types=1);

namespace App\Notifications\Member;

use App\Notifications\MemberNotification;
use App\Support\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The member's all-time rank moved.
 *
 * Sent by notifications:rank-changes, which compares today's standing against
 * users.last_notified_rank. Daily rather than on every ledger write: a rank is
 * relative, so it changes when *other people* upload too, and notifying on
 * every such shift would mean telling somebody they dropped a place while they
 * slept, several times a night.
 */
class RankChanged extends MemberNotification
{
    public function __construct(
        public readonly int $rank,
        public readonly ?int $previous,
    ) {}

    public function type(): string
    {
        return NotificationSettings::RANK_CHANGED;
    }

    public function improved(): bool
    {
        return $this->previous === null || $this->rank < $this->previous;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    public function payload(object $notifiable): array
    {
        return [
            'title' => __('You are now #:rank', ['rank' => $this->rank]),
            'body' => $this->previous === null
                ? __('Your first place on the all-time leaderboard.')
                : ($this->improved()
                    ? __('Up from #:previous.', ['previous' => $this->previous])
                    : __('Down from #:previous.', ['previous' => $this->previous])),
            'url' => route('leaderboard'),
            'icon' => $this->improved() ? 'trending-up' : 'trending-down',
        ];
    }

    /**
     * Never reached -- this type is in-app only -- but implemented so a
     * registry change cannot turn a queued job into a fatal error.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $payload = $this->payload($notifiable);

        return (new MailMessage)
            ->subject($payload['title'])
            ->line($payload['body'])
            ->action(__('See the leaderboard'), route('leaderboard'));
    }
}
