<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a subscription is in its life.
 *
 * Pending is the important one: a subscription exists from the moment somebody
 * starts paying, not from the moment the money lands. Without a row to attach
 * the payment to there is nothing for a callback to find, and a gateway that
 * calls back before the browser returns -- which they all do -- would have
 * nowhere to put the result.
 */
enum SubscriptionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Awaiting payment'),
            self::Active => __('Active'),
            self::Expired => __('Expired'),
            self::Cancelled => __('Cancelled'),
            self::Failed => __('Payment failed'),
        };
    }
}
