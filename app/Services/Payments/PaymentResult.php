<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * What a gateway says about one attempt.
 *
 * A value object rather than a raw array so that every driver is forced to
 * answer the same three questions -- did it succeed, what is your id for it,
 * and what exactly did you send -- and no caller has to guess at a gateway's
 * particular spelling of "success".
 */
final readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public bool $successful,
        public string $reference,
        public array $payload = [],
        public ?string $message = null,
        /** Where to send the member to finish paying, if the flow needs it. */
        public ?string $redirectUrl = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function success(string $reference, array $payload = []): self
    {
        return new self(true, $reference, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function failure(string $reference, ?string $message = null, array $payload = []): self
    {
        return new self(false, $reference, $payload, $message);
    }
}
