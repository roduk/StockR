<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['name', 'city', 'is_mobile', 'digest_enabled', 'digest_time', 'zero_alert_enabled', 'count_interval_days'])]
class Site extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_mobile' => 'boolean',
            'digest_enabled' => 'boolean',
            'zero_alert_enabled' => 'boolean',
        ];
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function shelves(): HasManyThrough
    {
        return $this->hasManyThrough(Shelf::class, Room::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Users who receive this site's alert mail: assigned, or with access to every site. */
    public function alertRecipients()
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->where('follows_alerts', true)
            ->where(fn ($query) => $query->where('all_sites', true)
                ->orWhereHas('sites', fn ($sites) => $sites->whereKey($this->id)))
            ->get();
    }

    /** "Manchester · 3 rooms", or "Mobile · no rooms" for a van. */
    public function summary(): string
    {
        if ($this->is_mobile) {
            return 'Mobile · no rooms';
        }

        $rooms = $this->rooms_count ?? $this->rooms()->count();

        return trim(($this->city ? $this->city.' · ' : '').$rooms.' '.str('room')->plural($rooms));
    }
}
