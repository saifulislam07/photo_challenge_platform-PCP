<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an exhibition is in its life.
 *
 * Two of these are decisions, two are consequences:
 *
 *   draft     an admin is still writing it. Invisible to members.
 *   upcoming  published, but the submission window has not opened yet.
 *   active    published, and the window is open.
 *   closed    the window has passed, or an admin ended it early.
 *
 * `draft` and `closed` are the admin's to set. `upcoming` and `active` are
 * purely a function of the clock against the window, so SyncExhibitionStatuses
 * maintains them -- nobody should have to remember to flip a switch at
 * midnight, and an exhibition whose status says "upcoming" three days into its
 * own window is the kind of thing members notice before staff do.
 *
 * Crucially, the *gate* on submitting never reads this: Exhibition::
 * isOpenForSubmissions() checks published-ness here but takes the window from
 * the dates. A stale status can therefore make the UI look wrong, but it can
 * never let somebody submit outside the window or lock them out inside it.
 */
enum ExhibitionStatus: string
{
    case Draft = 'draft';
    case Upcoming = 'upcoming';
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Upcoming => __('Upcoming'),
            self::Active => __('Open for submissions'),
            self::Closed => __('Closed'),
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft => 'default',
            self::Upcoming => 'info',
            self::Active => 'success',
            self::Closed => 'warning',
        };
    }

    /**
     * Can members see it at all?
     */
    public function isPublic(): bool
    {
        return $this !== self::Draft;
    }

    /**
     * Is this a state the clock is allowed to move the exhibition out of?
     *
     * A draft is not published yet and a closed exhibition is finished; moving
     * either automatically would override a decision somebody made on purpose.
     */
    public function followsTheClock(): bool
    {
        return $this === self::Upcoming || $this === self::Active;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $case): string => $case->value, self::cases()),
            array_map(fn (self $case): string => $case->label(), self::cases()),
        );
    }
}
