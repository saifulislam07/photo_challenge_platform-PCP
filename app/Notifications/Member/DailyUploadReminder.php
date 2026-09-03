<?php

declare(strict_types=1);

namespace App\Notifications\Member;

use App\Notifications\MemberNotification;
use App\Support\NotificationSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * An evening nudge, on a day the member has not uploaded yet.
 *
 * Sent by notifications:daily-reminder, which is the only thing that knows
 * whether today is still open and whether they have already been. This class
 * assumes both -- it is not a place to re-check, because a notification that
 * decides for itself whether to exist cannot be tested or scheduled sensibly.
 */
class DailyUploadReminder extends MemberNotification
{
    public function __construct(
        public readonly string $theme,
        public readonly int $points,
    ) {}

    public function type(): string
    {
        return NotificationSettings::DAILY_REMINDER;
    }

    /**
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    public function payload(object $notifiable): array
    {
        return [
            'title' => __("Today's photo is still missing"),
            'body' => __('The window closes at midnight. :theme', ['theme' => $this->theme]),
            'url' => route('challenge.today'),
            'icon' => 'camera',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__("Today's photo is still missing"))
            ->greeting(__('Still time.'))
            ->line(__('Today\'s theme is :theme.', ['theme' => $this->theme]))
            ->line(__('An upload is worth :points points, and the window closes at midnight.', [
                'points' => $this->points,
            ]))
            ->action(__('Upload today\'s photo'), route('challenge.today'))
            // Every reminder mail carries the way out of reminder mail. An
            // unsubscribe buried in settings is how a nudge becomes spam.
            ->line(__('You can turn these off in your notification settings.'));
    }
}
