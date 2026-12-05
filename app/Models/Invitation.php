<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['email', 'name', 'role', 'all_sites', 'site_ids', 'token', 'invited_by', 'invited_by_name', 'expires_at', 'accepted_at'])]
class Invitation extends Model
{
    use KeepsActorName;

    /** The user and the name kept for them; see KeepsActorName. */
    public const ACTOR = ['invited_by', 'invited_by_name'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'all_sites' => 'boolean',
            'site_ids' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function sites()
    {
        return Site::whereIn('id', $this->site_ids ?? [])->orderBy('id')->get();
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    public function siteNames(): string
    {
        return $this->all_sites ? 'All sites' : $this->sites()->pluck('name')->join(', ');
    }
}
