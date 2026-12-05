<?php

namespace App\Support;

use App\Models\Container;
use App\Models\Room;
use App\Models\Shelf;
use App\Models\Site;
use Illuminate\Validation\ValidationException;

/**
 * A shelf, a container on a shelf, a room with no shelf, or loose stock at
 * a site without rooms, written as a short token ("shelf-4", "container-9",
 * "room-2", "loose") so a form can carry it.
 */
class Place
{
    /** The room is only kept for stock straight in a room; a shelf knows its own. */
    public readonly ?Room $room;

    public function __construct(
        public readonly ?Shelf $shelf,
        public readonly ?Container $container,
        ?Room $room = null,
    ) {
        $this->room = $shelf ? null : $room;
    }

    /** Reads a token, refusing one that is not at the given site. */
    public static function fromToken(string $token, Site $site): self
    {
        [$kind, $id] = explode('-', $token, 2) + [null, null];

        $place = match ($kind) {
            'container' => ($container = Container::with('shelf.room')->find((int) $id)) ? new self($container->shelf, $container) : null,
            'shelf' => ($shelf = Shelf::with('room')->find((int) $id)) ? new self($shelf, null) : null,
            'room' => ($room = Room::find((int) $id)) ? new self(null, null, $room) : null,
            'loose' => $site->is_mobile ? new self(null, null) : null,
            default => null,
        };

        if (! $place || ($place->shelf && $place->shelf->room->site_id !== $site->id) || ($place->room && $place->room->site_id !== $site->id)) {
            throw ValidationException::withMessages(['place' => 'That place is not at '.$site->name.'.']);
        }

        return $place;
    }

    /**
     * A shelf or container label at this site. Codes are kept as typed, so
     * "a-04" finds A-04 however the label was scanned or typed.
     */
    public static function fromCode(string $code, Site $site): ?self
    {
        $code = mb_strtolower(trim($code));
        $rooms = $site->rooms()->pluck('id');
        $container = Container::with('shelf.room')->whereRaw('lower(code) = ?', [$code])->whereHas('shelf', fn ($shelf) => $shelf->whereIn('room_id', $rooms))->first();

        if ($container) {
            return new self($container->shelf, $container);
        }

        $shelf = Shelf::with('room')->whereRaw('lower(code) = ?', [$code])->whereIn('room_id', $rooms)->first();

        return $shelf ? new self($shelf, null) : null;
    }

    public function token(): string
    {
        return match (true) {
            $this->container !== null => 'container-'.$this->container->id,
            $this->shelf !== null => 'shelf-'.$this->shelf->id,
            $this->room !== null => 'room-'.$this->room->id,
            default => 'loose',
        };
    }

    public function code(): string
    {
        return $this->container?->code ?? $this->shelf?->code ?? $this->room?->name ?? 'loose';
    }

    /** "Hall A › A-04 › A-04-1", or "Hall A" for stock straight in the room */
    public function path(): string
    {
        return match (true) {
            $this->shelf !== null => collect([$this->shelf->room?->name, $this->shelf->code, $this->container?->code])->filter()->join(' › '),
            $this->room !== null => $this->room->name,
            default => 'Loose',
        };
    }

    /**
     * Every room, shelf and container at a site, for the place picker.
     *
     * @return list<array{id: int, token: string, name: string, shelves: list<array{token: string, code: string, holds: ?string, containers: list<array{token: string, code: string, holds: ?string}>}>}>
     */
    public static function tree(Site $site): array
    {
        return $site->rooms()->with('shelves.containers')->orderBy('name')->get()
            ->map(fn ($room) => [
                'id' => $room->id,
                'token' => 'room-'.$room->id,
                'name' => $room->name,
                'shelves' => $room->shelves->sortBy('code', SORT_NATURAL)->values()->map(fn ($shelf) => [
                    'token' => 'shelf-'.$shelf->id,
                    'code' => $shelf->code,
                    'holds' => $shelf->holds,
                    'containers' => $shelf->containers->map(fn ($container) => [
                        'token' => 'container-'.$container->id,
                        'code' => $container->code,
                        'holds' => $container->holds,
                    ])->values()->all(),
                ])->all(),
            ])->all();
    }
}
