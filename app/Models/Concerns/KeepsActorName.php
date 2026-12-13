<?php

namespace App\Models\Concerns;

use App\Models\ApiKey;
use App\Models\User;

/**
 * Keeps the acting person's name on the row beside their user id, copied when
 * the row is created, so the row still names them after their user is deleted.
 * The model's ACTOR constant names the two columns: [user id, name].
 */
trait KeepsActorName
{
    public static function bootKeepsActorName(): void
    {
        static::creating(function (self $model) {
            [$id, $name] = static::ACTOR;

            if ($model->{$id} && blank($model->{$name})) {
                $model->{$name} = User::whereKey($model->{$id})->value('name');
            }
        });
    }

    /** Who did it, as they were named at the time; null when nobody is recorded. */
    public function actorName(): ?string
    {
        return $this->{static::ACTOR[1]};
    }

    /** "R. Okafor", or an API key's name as it stands */
    public function actorShortName(): ?string
    {
        $name = $this->actorName();

        if ($name === null || ApiKey::isActorLabel($name)) {
            return $name;
        }

        return User::shorten($name);
    }
}
