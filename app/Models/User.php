<?php

namespace App\Models;

use App\Services\AccountMailBudget;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RecruiterProfile|null $recruiterProfile
 * @property-read CandidateProfile|null $candidateProfile
 * @property-read Company|null $ownedCompany
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        if ($this->hasVerifiedEmail()) {
            return;
        }
        if (! AccountMailBudget::reserve($this->email, true)) {
            throw ValidationException::withMessages(['email' => AccountMailBudget::waiting($this->email) ? 'Check your inbox. A verification link is already active.' : 'Daily email limit reached. Try again tomorrow.']);
        }
        try {
            $this->notify(new VerifyEmail);
        } catch (TransportExceptionInterface $e) {
            AccountMailBudget::release($this->email);
            throw ValidationException::withMessages(['email' => 'Delivery failed. Sign in and request a new verification link.']);
        }
    }

    public function sendPasswordResetNotification($token): void
    {
        if (AccountMailBudget::reserve($this->email, false)) {
            try {
                parent::sendPasswordResetNotification($token);
            } catch (TransportExceptionInterface) {
                // Keep the same response as an unknown address, and allow a retry after an outage.
                Password::broker()->deleteToken($this);
            }
        }
    }

    /** @return HasOne<RecruiterProfile, $this> */
    public function recruiterProfile(): HasOne
    {
        return $this->hasOne(RecruiterProfile::class);
    }

    /** @return HasOne<CandidateProfile, $this> */
    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    /** @return HasOne<Company, $this> */
    public function ownedCompany(): HasOne
    {
        return $this->hasOne(Company::class, 'user_id');
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}
