<?php

namespace App\Enums;

/** The option lists behind the cable and optic dropdowns. */
enum NetworkList: string
{
    case CableKind = 'cable_kind';
    case Connector = 'connector';
    case Colour = 'colour';
    case FormFactor = 'form_factor';
    case Speed = 'speed';
    case Reach = 'reach';

    public function label(): string
    {
        return match ($this) {
            self::CableKind => 'Cable kinds',
            self::Connector => 'Connectors',
            self::Colour => 'Colours',
            self::FormFactor => 'Form factors',
            self::Speed => 'Speeds',
            self::Reach => 'Reaches',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::CableKind => 'Copper kinds take a colour; fibre kinds do not.',
            self::Connector => 'Shown for cable kinds of the same medium. "Either" shows for all.',
            self::Colour => 'For copper cables only.',
            self::FormFactor => 'Optics are grouped by these.',
            self::Speed => 'Line rate, like 10G or 100G.',
            self::Reach => 'Optic type, like SR or LR4.',
        };
    }

    public function category(): NetworkCategory
    {
        return in_array($this, [self::CableKind, self::Connector, self::Colour], true) ? NetworkCategory::Cable : NetworkCategory::Optic;
    }

    /** Kinds and connectors are copper or fibre, so the form can match them up. */
    public function hasMedium(): bool
    {
        return in_array($this, [self::CableKind, self::Connector], true);
    }

    /** The network_parts column that points at this list. */
    public function column(): string
    {
        return match ($this) {
            self::CableKind, self::FormFactor => 'kind_id',
            self::Connector => 'connector_id',
            self::Colour => 'colour_id',
            self::Speed => 'speed_id',
            self::Reach => 'reach_id',
        };
    }

    /**
     * Common values a stock manager can add in one go from an empty list.
     *
     * @return array<string, ?string> name => medium
     */
    public function starter(): array
    {
        return match ($this) {
            self::CableKind => [
                'Cat5e' => 'copper', 'Cat6' => 'copper', 'Cat6a' => 'copper', 'DAC twinax' => 'copper',
                'SM fibre OS2' => 'fibre', 'MM fibre OM3' => 'fibre', 'MM fibre OM4' => 'fibre',
            ],
            self::Connector => [
                'RJ45' => 'copper', 'SFP+ to SFP+' => 'copper', 'SFP28 to SFP28' => 'copper', 'QSFP28 to QSFP28' => 'copper',
                'LC-LC' => 'fibre', 'LC-SC' => 'fibre', 'SC-SC' => 'fibre', 'MPO-12' => 'fibre',
            ],
            self::Colour => array_fill_keys(['Grey', 'Blue', 'Red', 'Green', 'Yellow', 'Orange', 'Purple', 'Black', 'White'], null),
            self::FormFactor => array_fill_keys(['SFP', 'SFP+', 'SFP28', 'QSFP+', 'QSFP28', 'QSFP-DD', 'OSFP'], null),
            self::Speed => array_fill_keys(['1G', '10G', '25G', '40G', '100G', '400G'], null),
            self::Reach => array_fill_keys(['SR', 'LR', 'ER', 'ZR', 'SR4', 'LR4', 'DR4', 'FR4', 'BASE-T'], null),
        };
    }

    /** @return list<self> */
    public static function forCategory(NetworkCategory $category): array
    {
        return array_values(array_filter(self::cases(), fn (self $list) => $list->category() === $category));
    }
}
