<?php

namespace App\Jobs;

use App\Mail\CredentialsMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/** Encrypted because the payload holds a temporary password while it waits. */
class SendCredentialsEmail implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Gmail allows about 500 a day; the rest is left for password resets. */
    private const DAILY_LIMIT = 400;

    private const LIMITER_KEY = 'credentials-mail';

    /** Real send failures allowed. Waiting for tomorrow's allowance does not count. */
    public int $maxExceptions = 6;

    /** Seconds between retries after a failure: 1m, 10m, 1h, 3h, 6h. */
    public array $backoff = [60, 600, 3600, 10800, 21600];

    /** If the user was hard-deleted while the job waited, drop it instead of retrying. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly User $user, public readonly string $password) {}

    /** Long enough for about 12,000 queued emails at 400 a day. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDays(30);
    }

    public function handle(): void
    {
        // Today's allowance is used up: put the job back until it resets.
        if (RateLimiter::tooManyAttempts(self::LIMITER_KEY, self::DAILY_LIMIT)) {
            $this->release(RateLimiter::availableIn(self::LIMITER_KEY) + random_int(1, 600));

            return;
        }

        // SerializesModels reloads the user, so this is their current state.
        $user = $this->user;

        // Never send a password that no longer works.
        if (
            $user->trashed()
            || !$user->is_active
            || !$user->force_password_change
            || $user->last_login_at !== null
            || !Hash::check($this->password, $user->password)
        ) {
            Log::info('Credentials email skipped: it would no longer be valid', [
                'user_id' => $user->id,
            ]);

            return;
        }

        RateLimiter::hit(self::LIMITER_KEY, 86400);

        Mail::to($user->email)->send(new CredentialsMail($user, $this->password));
    }

    /** Called once the job has finally failed. Without this the failure is invisible. */
    public function failed(\Throwable $e): void
    {
        Log::error('Credentials email permanently failed', [
            'user_id' => $this->user->id,
            'email'   => $this->user->email,
            'error'   => $e->getMessage(),
        ]);
    }
}
