<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\UserSubscription;
use Illuminate\Http\Request;

/**
 * What every payment provider has to be able to do.
 *
 * The interface exists because bKash is the first gateway, not the only one --
 * SSLCommerz is next, and cards after that. Everything above this line
 * (SubscriptionService, the controller, the pages) is written against these
 * three methods, so a second provider is a new class and a config entry rather
 * than a second copy of the purchase flow.
 */
interface PaymentGateway
{
    /**
     * The identifier stored on the payment row.
     */
    public function name(): string;

    /**
     * Begin an attempt, returning where to send the member.
     */
    public function begin(UserSubscription $subscription): PaymentResult;

    /**
     * Read a callback or webhook, and say whether the money actually moved.
     *
     * **Implementations must verify against the gateway rather than trusting
     * the request.** A callback arrives over the open internet with whatever
     * body its sender chose; a driver that reads "status=success" out of it
     * and believes it is a driver that gives away subscriptions to anybody who
     * can write a POST.
     */
    public function verify(Request $request): PaymentResult;
}
