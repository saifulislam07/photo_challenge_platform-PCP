<?php

declare(strict_types=1);

namespace App\Services\Payments\Gateways;

use App\Models\UserSubscription;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentResult;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A gateway that always says yes, for local development and the test suite.
 *
 * **Refuses to run in production.** The whole point of this class is to hand
 * out subscriptions without payment, so the one thing it must never be is
 * quietly selected on a live install by a missing config value.
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function begin(UserSubscription $subscription): PaymentResult
    {
        $this->guard();

        return new PaymentResult(
            successful: true,
            reference: 'fake-'.Str::uuid(),
            redirectUrl: route('membership.callback', [
                'gateway' => $this->name(),
                'paymentID' => 'fake-'.$subscription->getKey(),
            ]),
        );
    }

    public function verify(Request $request): PaymentResult
    {
        $this->guard();

        $reference = (string) $request->query('paymentID', 'fake-'.Str::uuid());

        // A way to exercise the failure path without a real declined card.
        if ($request->query('fail') !== null) {
            return PaymentResult::failure($reference, __('The payment was not completed.'));
        }

        return PaymentResult::success($reference, ['gateway' => 'fake']);
    }

    private function guard(): void
    {
        abort_if(app()->isProduction(), 500, 'The fake payment gateway cannot run in production.');
    }
}
