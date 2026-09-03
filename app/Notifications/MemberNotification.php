<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Support\NotificationSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The shape every member-facing notification takes.
 *
 * Two things live here so that no subclass can forget them.
 *
 * **Queued, always.** ShouldQueue is on the base class rather than on each
 * notification, because a member-facing notification is sent from inside a web
 * request -- an upload, a selection, a settled exhibition -- and one that
 * delivers synchronously puts an SMTP round trip in front of a page load.
 *
 * **Preference-aware.** via() asks the member which channels they want rather
 * than declaring a fixed list. That means the settings page genuinely controls
 * delivery: a subclass cannot accidentally bypass it, because it never gets to
 * answer the question.
 *
 * @see NotificationSettings for the registry of types.
 */
abstract class MemberNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The key in NotificationSettings::types() this notification belongs to.
     */
    abstract public function type(): string;

    /**
     * What the in-app list shows.
     *
     * @return array{title: string, body: string, url: string|null, icon: string}
     */
    abstract public function payload(object $notifiable): array;

    abstract public function toMail(object $notifiable): MailMessage;

    /**
     * The channels this member has left switched on for this type.
     *
     * An empty list is a valid answer: Laravel sends nothing, which is exactly
     * what somebody who turned everything off asked for.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return [];
        }

        return $notifiable->notificationChannels($this->type());
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [...$this->payload($notifiable), 'type' => $this->type()];
    }
}
