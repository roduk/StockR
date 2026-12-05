<?php

namespace App\Enums;

enum NetworkCategory: string
{
    case Cable = 'cable';
    case Optic = 'optic';

    /** "Cables", "Optics" */
    public function plural(): string
    {
        return $this === self::Cable ? 'Cables' : 'Optics';
    }

    public function singular(): string
    {
        return $this === self::Cable ? 'cable' : 'optic';
    }

    /** The list that groups this category's rows: cable kind or optic form factor. */
    public function groupList(): NetworkList
    {
        return $this === self::Cable ? NetworkList::CableKind : NetworkList::FormFactor;
    }

    public function routeName(): string
    {
        return $this === self::Cable ? 'network.cables' : 'network.optics';
    }

    /** How movement fields name this stock: "cables.in", "optics.out". */
    public function fieldKey(): string
    {
        return $this === self::Cable ? 'cables' : 'optics';
    }
}
