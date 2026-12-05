<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'role', 'all_sites', 'current_site_id', 'follows_alerts', 'theme', 'last_active_at', 'deactivated_at', 'password_change_required'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_active_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'all_sites' => 'boolean',
            'follows_alerts' => 'boolean',
            'password_change_required' => 'boolean',
        ];
    }

    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class);
    }

    public function currentSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'current_site_id');
    }

    /** @return Collection<int, Site> */
    public function accessibleSites(): Collection
    {
        return $this->all_sites ? Site::orderBy('id')->get() : $this->sites()->orderBy('sites.id')->get();
    }

    public function canAccessSite(Site $site): bool
    {
        return $this->all_sites || $this->sites()->whereKey($site->id)->exists();
    }

    /**
     * The site the user is working in, falling back to the first one they can see.
     */
    public function workingSite(): ?Site
    {
        $site = $this->currentSite;

        if ($site && $this->canAccessSite($site)) {
            return $site;
        }

        $site = $this->accessibleSites()->first();

        if ($site) {
            $this->forceFill(['current_site_id' => $site->id])->saveQuietly();
        }

        return $site;
    }

    public function initials(): string
    {
        return Str::of($this->name)->explode(' ')->filter()->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))->take(2)->implode('');
    }

    /** The themes a person can pick on their account; the first is the default. */
    public const THEMES = ['light' => 'Light', 'dark' => 'Dark'];

    /** The theme to draw a page in: the person's choice, or light when signed out. */
    public static function themeFor(?self $user): string
    {
        return $user && array_key_exists($user->theme, self::THEMES) ? $user->theme : 'light';
    }

    /** "Rita Okafor" reads as "R. Okafor" in tables and logs. */
    public function shortName(): string
    {
        return self::shorten($this->name);
    }

    /** The same shortening for a name kept on a row after its user may be gone. */
    public static function shorten(string $name): string
    {
        $parts = Str::of($name)->explode(' ')->filter()->values();

        if ($parts->count() < 2) {
            return $name;
        }

        return Str::substr($parts->first(), 0, 1).'. '.$parts->last();
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
