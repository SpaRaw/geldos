<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\Locale;
use App\Domain\Identity\TwoFactorMethod;
use App\Jobs\SendPasswordResetNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

/**
 * @property SharedAccountMember|null $pivot set when loaded through SharedAccount::members()
 */
#[Fillable(['username', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'friend_token', 'friend_token_hash', 'two_factor_method', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_step', 'two_factor_email_code_hash', 'two_factor_email_code_expires_at', 'two_factor_email_code_attempts'])]
final class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /**
     * Mirrors the column defaults so a freshly created model matches the stored row.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => Locale::DEFAULT->value,
        'paypal_me_name' => null,
    ];

    public function preferredLocale(): string
    {
        return $this->locale->value;
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification());
    }

    /**
     * Two-factor login is active once the second factor was confirmed.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_method !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Called by the password broker. Queued, see the job.
     *
     * @param string $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        SendPasswordResetNotification::dispatch($this, $token);
    }

    /**
     * @return HasMany<SavingsGoal, $this>
     */
    public function savingsGoals(): HasMany
    {
        return $this->hasMany(SavingsGoal::class);
    }

    /**
     * @return HasMany<RecurringTransaction, $this>
     */
    public function recurringTransactions(): HasMany
    {
        return $this->hasMany(RecurringTransaction::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * The friend token is encrypted at rest; `friend_token_hash` is the only searchable form of it.
     *
     * @return array{email_verified_at: 'datetime', password: 'hashed', locale: Locale::class, two_factor_method: 'App\Domain\Identity\TwoFactorMethod', two_factor_secret: 'encrypted', two_factor_confirmed_at: 'datetime', two_factor_last_step: 'integer', two_factor_email_code_expires_at: 'datetime', two_factor_email_code_attempts: 'integer', friend_token: 'encrypted'}
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'locale' => Locale::class,
            'two_factor_method' => TwoFactorMethod::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'two_factor_email_code_expires_at' => 'datetime',
            'two_factor_email_code_attempts' => 'integer',
            'friend_token' => 'encrypted',
        ];
    }
}
