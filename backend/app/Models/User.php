<?php

namespace App\Models;

use App\Enums\CompanyRole;
use App\Enums\UserRole;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property UserRole $role
 * @property string $locale
 * @property ?string $pending_email
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasEmailAuthentication, HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'role' => 'member',
        'locale' => 'en',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'has_email_authentication' => 'boolean',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withPivot('role')->withTimestamps();
    }

    /**
     * The address a verification link confirms: a requested new address while
     * one is pending (see AccountSecurityController), otherwise the current one.
     */
    public function getEmailForVerification(): string
    {
        return $this->pending_email ?? $this->email;
    }

    /** Verification links go to the address they confirm; everything else to the current one. */
    public function routeNotificationForMail(mixed $notification = null): string
    {
        return $notification instanceof QueuedVerifyEmail ? $this->getEmailForVerification() : $this->email;
    }

    /** Deleting this user would leave a company without an owner. */
    public function isOnlyOwnerOfACompany(): bool
    {
        return $this->companies()->wherePivot('role', CompanyRole::Owner->value)->get()
            ->contains(fn (Company $company) => $company->members()->wherePivot('role', CompanyRole::Owner->value)->count() === 1);
    }

    public function isPlatformAdmin(): bool
    {
        return $this->role === UserRole::PlatformAdmin;
    }

    /** The admin dashboard (/admin) is for the platform team, with a verified email. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isPlatformAdmin() && $this->hasVerifiedEmail();
    }

    /** Admin panel sign-ins ask for a code sent by email (AdminPanelProvider). */
    public function hasEmailAuthentication(): bool
    {
        return (bool) $this->getAttribute('has_email_authentication');
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->forceFill(['has_email_authentication' => $condition])->save();
    }

    /** Emails and notifications are sent in the user's own language. */
    public function preferredLocale(): string
    {
        return $this->locale;
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /** @param  string  $token */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }
}
