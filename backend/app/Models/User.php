<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\Locale;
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

#[Fillable(['username', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'friend_token'])]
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
     * Get the attributes that should be cast.
     *
     * @return array{email_verified_at: 'datetime', password: 'hashed', locale: Locale::class}
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'locale' => Locale::class,
        ];
    }
}
