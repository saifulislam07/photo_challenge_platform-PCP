<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Auth;

use App\Http\Controllers\Admin\Auth\TwoFactorChallengeController;
use App\Models\User;
use App\Support\Admin\AuthLogger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Validates a TOTP code, or a one-time recovery code, against the parked user.
 *
 * Throttled on its own key so that guessing six digits is bounded the same way
 * password guessing is -- without it, an attacker who already has the password
 * would have a million tries at the second factor and all the time they liked.
 */
class TwoFactorChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string'],
            'recovery_code' => ['nullable', 'string'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(User $user): void
    {
        $this->ensureIsNotRateLimited();

        if ($this->validRecoveryCode($user) || $this->validCode($user)) {
            RateLimiter::clear($this->throttleKey());

            return;
        }

        RateLimiter::hit($this->throttleKey(), $this->decaySeconds());

        app(AuthLogger::class)->failed($this, $user->email);

        throw ValidationException::withMessages([
            'code' => __('The provided two factor authentication code was invalid.'),
        ]);
    }

    /**
     * A recovery code is single-use: it is swapped for a fresh one the moment
     * it works, so the same slip of paper cannot sign somebody in twice.
     */
    private function validRecoveryCode(User $user): bool
    {
        $code = (string) $this->input('recovery_code', '');

        if ($code === '') {
            return false;
        }

        $match = collect($user->recoveryCodes())->first(
            fn (string $stored): bool => hash_equals($stored, $code),
        );

        if ($match === null) {
            return false;
        }

        $user->replaceRecoveryCode($match);

        return true;
    }

    private function validCode(User $user): bool
    {
        $code = (string) $this->input('code', '');

        if ($code === '' || $user->two_factor_secret === null) {
            return false;
        }

        return app(TwoFactorAuthenticationProvider::class)->verify(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            $code,
        );
    }

    /**
     * Keyed on the account being challenged plus the IP -- deliberately not on
     * the session id, which an attacker resets for free by dropping a cookie,
     * making the limiter something they can simply step around.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(
            'admin-2fa|'.$this->session()->get(TwoFactorChallengeController::PENDING_ID).'|'.$this->ip()
        );
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), $this->maxAttempts())) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'code' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ]),
        ]);
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('admin-kit.auth.throttle.max_attempts', 5));
    }

    private function decaySeconds(): int
    {
        return max(1, (int) config('admin-kit.auth.throttle.decay_minutes', 1)) * 60;
    }
}
