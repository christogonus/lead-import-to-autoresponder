<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Concerns\HasTeams;
use App\Enums\BillingPlan;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Paddle\Billable;
use Laravel\Paddle\Subscription;

#[Fillable(['name', 'email', 'password', 'current_team_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, HasTeams, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'complimentary_granted_at' => 'datetime',
            'complimentary_until' => 'datetime',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * Determine whether the user is paying for Lead2Crm right now. A
     * subscription that is cancelled but not yet expired still counts.
     */
    public function hasActiveSubscription(): bool
    {
        return $this->subscribed() || $this->hasComplimentaryAccess();
    }

    /**
     * Determine whether the user may use the admin area: their address is
     * listed in ADMIN_EMAILS and they have proved they own it.
     */
    public function isAdmin(): bool
    {
        return $this->hasVerifiedEmail()
            && in_array(strtolower($this->email), config('admin.emails'), true);
    }

    /**
     * Determine whether an admin has given the user Lead2Crm free of charge,
     * and that grant has not run out.
     */
    public function hasComplimentaryAccess(): bool
    {
        return $this->complimentary_granted_at !== null
            && ($this->complimentary_until === null || $this->complimentary_until->isFuture());
    }

    /**
     * Give the user Lead2Crm free of charge, until the given moment or, with
     * none, until it is revoked.
     */
    public function grantComplimentaryAccess(?CarbonInterface $until = null): void
    {
        $this->forceFill([
            'complimentary_granted_at' => now(),
            'complimentary_until' => $until,
        ])->save();
    }

    /**
     * End the user's complimentary access straight away.
     */
    public function revokeComplimentaryAccess(): void
    {
        $this->forceFill([
            'complimentary_granted_at' => null,
            'complimentary_until' => null,
        ])->save();
    }

    /**
     * Get the billing cycle the user's subscription is on, if any.
     */
    public function currentPlan(): ?BillingPlan
    {
        /** @var Subscription|null $subscription */
        $subscription = $this->subscription();

        if (! $subscription?->valid()) {
            return null;
        }

        return BillingPlan::fromPriceId($subscription->items()->value('price_id'));
    }
}
