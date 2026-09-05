<?php

declare(strict_types=1);

namespace App\Services\Payments\Gateways;

use App\Models\UserSubscription;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * bKash Tokenized Checkout.
 *
 * Three calls: grant a token, create a payment, execute it. The member is sent
 * to bKash's own page in between, and comes back with a paymentID.
 *
 * **The callback is never trusted.** bKash returns the member to a URL of our
 * choosing carrying a paymentID and a status, both of which are just query
 * parameters somebody could type. verify() therefore ignores the status
 * entirely and calls /execute against bKash with the id, treating bKash's own
 * answer as the only one that counts. A gateway driver that believes its query
 * string is a gateway driver that gives subscriptions away.
 *
 * Credentials come from config('services.bkash') and have no defaults --
 * see config/services.php. An unconfigured install throws rather than sending
 * empty strings to a live endpoint.
 */
class BkashGateway implements PaymentGateway
{
    /**
     * Tokens last an hour; this refreshes at fifty minutes so a request never
     * races the expiry it just checked.
     */
    private const TOKEN_TTL = 3000;

    public function name(): string
    {
        return 'bkash';
    }

    public function begin(UserSubscription $subscription): PaymentResult
    {
        $reference = 'SUB-'.$subscription->getKey().'-'.now()->timestamp;

        try {
            $response = $this->request('POST', '/checkout/create', [
                'mode' => '0011',
                'payerReference' => (string) $subscription->user_id,
                'callbackURL' => route('membership.callback', ['gateway' => $this->name()]),
                'amount' => number_format($subscription->plan->price / 100, 2, '.', ''),
                'currency' => 'BDT',
                'intent' => 'sale',
                'merchantInvoiceNumber' => $reference,
            ]);
        } catch (ConnectionException|RuntimeException $e) {
            Log::error('bKash create failed', ['error' => $e->getMessage()]);

            return PaymentResult::failure($reference, __('We could not reach bKash. Please try again.'));
        }

        $paymentId = $response['paymentID'] ?? null;

        if (! is_string($paymentId) || $paymentId === '') {
            return PaymentResult::failure(
                $reference,
                $this->messageFrom($response),
                $response,
            );
        }

        // The paymentID is what comes back on the callback, so it -- not our
        // invoice number -- is the reference the payment row is found by.
        return new PaymentResult(
            successful: true,
            reference: $paymentId,
            payload: $response,
            redirectUrl: is_string($response['bkashURL'] ?? null) ? $response['bkashURL'] : null,
        );
    }

    public function verify(Request $request): PaymentResult
    {
        $paymentId = (string) $request->query('paymentID', '');

        if ($paymentId === '') {
            return PaymentResult::failure('', __('The payment reference was missing.'));
        }

        // The status in the query string is ignored on purpose. Only bKash's
        // answer to /execute decides whether money moved.
        try {
            $response = $this->request('POST', '/checkout/execute', ['paymentID' => $paymentId]);
        } catch (ConnectionException|RuntimeException $e) {
            Log::error('bKash execute failed', ['payment_id' => $paymentId, 'error' => $e->getMessage()]);

            return PaymentResult::failure($paymentId, __('We could not confirm the payment with bKash.'));
        }

        $status = $response['transactionStatus'] ?? null;

        if ($status !== 'Completed') {
            return PaymentResult::failure($paymentId, $this->messageFrom($response), $response);
        }

        return PaymentResult::success($paymentId, $response);
    }

    /**
     * A token, cached for just under its lifetime.
     *
     * Cached because a grant costs a round trip and bKash rate-limits them --
     * one per checkout would double the latency of every purchase.
     */
    private function token(): string
    {
        return Cache::remember('bkash:token', self::TOKEN_TTL, function (): string {
            $response = Http::asJson()
                ->withHeaders([
                    'username' => $this->config('username'),
                    'password' => $this->config('password'),
                ])
                ->post($this->config('base_url').'/checkout/token/grant', [
                    'app_key' => $this->config('app_key'),
                    'app_secret' => $this->config('app_secret'),
                ])
                ->throw()
                ->json();

            $token = is_array($response) ? ($response['id_token'] ?? null) : null;

            if (! is_string($token) || $token === '') {
                throw new RuntimeException('bKash did not return a token.');
            }

            return $token;
        });
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $body): array
    {
        $response = Http::asJson()
            ->withHeaders([
                'Authorization' => $this->token(),
                'X-APP-Key' => $this->config('app_key'),
            ])
            ->send($method, $this->config('base_url').$path, ['json' => $body])
            ->throw()
            ->json();

        return is_array($response) ? $response : [];
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function messageFrom(array $response): string
    {
        $message = $response['statusMessage'] ?? $response['errorMessage'] ?? null;

        return is_string($message) && $message !== ''
            ? $message
            : __('The payment was not completed.');
    }

    /**
     * No defaults: an unconfigured install must fail loudly here rather than
     * quietly sending empty credentials to a live endpoint.
     */
    private function config(string $key): string
    {
        $value = config("services.bkash.{$key}");

        if (! is_string($value) || $value === '') {
            throw new RuntimeException("bKash is not configured: services.bkash.{$key} is missing.");
        }

        return $value;
    }
}
