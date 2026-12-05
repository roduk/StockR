<?php

namespace App\Enums;

enum MovementType: string
{
    case In = 'in';
    case Out = 'out';
    case Adjust = 'adjust';
    case Reversal = 'reversal';
    case Move = 'move';

    public function label(): string
    {
        return match ($this) {
            self::Adjust => 'Count',
            self::Reversal => 'Undo',
            default => ucfirst($this->value),
        };
    }

    public function tag(): string
    {
        return match ($this) {
            self::In => 'tag-accent',
            self::Out => 'tag-neutral',
            self::Adjust, self::Reversal, self::Move => 'tag-outline',
        };
    }
}
