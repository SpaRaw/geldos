<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\Identity\Locale;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['username', 'email', 'password'])]
<<<<<<< HEAD
#[Hidden(['password', 'remember_token', 'friend_token'])]
final class User extends Authenticatable
=======
#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable implements HasLocalePreference
>>>>>>> d8ebe0c (feat(identity): add user settings API for language and PayPal.me (#10))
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
