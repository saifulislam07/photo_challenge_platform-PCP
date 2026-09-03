<?php

declare(strict_types=1);

namespace App\Notifications\Member;

use App\Models\PointsLogEntry;
use App\Notifications\MemberNotification;
use App\Support\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Points moved for a reason worth mentioning.
 *
 * **Not** sent for a routine daily upload. That happens every day by design,
 * and a notification for the expected outcome of the thing you just did is
 * noise -- the upload page already said "+10 points" a second earlier. What
 * this is for is the ones that arrive without the member doing anything at
 * that moment: a streak bonus, a selection bonus, a missed-day deduction, an
 * admin adjustment.
 *
 * In-app only, per NotificationSettings -- see the reasoning there.
 */
class PointsUpdated extends MemberNotification
{
    public function __construct(public readonly PointsLogEntry $entry) {}

    public function type(): string
    {
        return NotificationSettings::POINTS_UPDATED;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    public function payload(object $notifiable): array
    {
        $points = $this->entry->points;

        return [
            'title' => $points >= 0
                ? __('+:points points', ['points' => $points])
                : __(':points points', ['points' => $points]),
            'body' => $this->entry->reason->label(),
            'url' => route('challenge.points'),
            'icon' => $points >= 0 ? 'trending-up' : 'trending-down',
        ];
    }

    /**
     * Never reached -- 'mail' is not among this type's channels -- but the
     * base class requires an implementation, and returning something correct
     * beats throwing from a queued job if the registry ever changes.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $payload = $this->payload($notifiable);

        return (new MailMessage)
            ->subject($payload['title'])
            ->line($payload['body'])
            ->action(__('See your points'), route('challenge.points'));
    }
}
