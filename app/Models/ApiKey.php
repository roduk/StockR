<?php

namespace App\Models;

use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A key another system sends to use the API. Each permission is allowed or
 * denied per key; anything not allowed is denied. Changes made with a key
 * are recorded under the key's name, not under a person.
 */
#[Fillable(['name', 'permissions', 'created_by', 'created_by_name'])]
#[Hidden(['hash'])]
class ApiKey extends Model
{
    use KeepsActorName;

    public const ACTOR = ['created_by', 'created_by_name'];

    /** What a key can be allowed to do, in the order the admin page lists them. */
    public const PERMISSIONS = [
        'sites:read' => 'Read sites and their places',
        'items:read' => 'Read items and their stock',
        'items:write' => 'Create and change items',
        'movements:read' => 'Read the Movement Log',
        'movements:write' => 'Check stock in and out',
        'reservations:read' => 'Read reservations',
        'reservations:write' => 'Reserve stock and remove reservations',
    ];

    /** Added to the key's name wherever it stands in for a person, such as the Movement Log. */
    public const ACTOR_SUFFIX = ' (API)';

    private const TOKEN_START = 'stockr_';

    /** Seconds between saves of last_used_at, so busy keys do not write on every request. */
    private const USE_GRANULARITY = 60;

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Makes a key and returns it with the secret, which is never stored and
     * cannot be shown again.
     *
     * @param  list<string>  $permissions
     * @return array{0: self, 1: string}
     */
    public static function issue(string $name, array $permissions, User $by): array
    {
        $secret = self::TOKEN_START.Str::random(40);

        $key = new self([
            'name' => $name,
            'permissions' => self::onlyKnown($permissions),
            'created_by' => $by->id,
            'created_by_name' => $by->name,
        ]);
        $key->forceFill(['hash' => self::hash($secret), 'prefix' => Str::substr($secret, 0, 12)])->save();

        return [$key, $secret];
    }

    public static function findBySecret(string $secret): ?self
    {
        return $secret === '' ? null : self::where('hash', self::hash($secret))->first();
    }

    /** @param  list<string>  $permissions */
    public function grant(array $permissions): void
    {
        $this->update(['permissions' => self::onlyKnown($permissions)]);
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }

    public function markUsed(): void
    {
        if (! $this->last_used_at || $this->last_used_at->diffInSeconds(now()) >= self::USE_GRANULARITY) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }

    /**
     * Who the ledger records for changes made with this key: a person who
     * does not exist, carrying only the key's name, so movements keep a name
     * and no user id.
     */
    public function actor(): User
    {
        return (new User)->forceFill(['name' => $this->actorLabel()]);
    }

    public function actorLabel(): string
    {
        return $this->name.self::ACTOR_SUFFIX;
    }

    /** "Parts sync (API)" is a key's name in a log, not a person's, so it is never shortened. */
    public static function isActorLabel(string $name): bool
    {
        return str_ends_with($name, self::ACTOR_SUFFIX);
    }

    /** @return list<string> */
    private static function onlyKnown(array $permissions): array
    {
        return array_values(array_intersect(array_keys(self::PERMISSIONS), $permissions));
    }

    private static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
