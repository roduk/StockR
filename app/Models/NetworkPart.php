<?php

namespace App\Models;

use App\Enums\NetworkCategory;
use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** One distinct cable or optic: Cat6a 2m grey RJ45, or SFP+ 10G SR Finisar. */
#[Fillable(['category', 'kind_id', 'length_m', 'colour_id', 'connector_id', 'speed_id', 'reach_id', 'manufacturer_id', 'low_stock_at', 'created_by', 'created_by_name'])]
class NetworkPart extends Model
{
    use KeepsActorName;

    /** The user and the name kept for them; see KeepsActorName. */
    public const ACTOR = ['created_by', 'created_by_name'];

    protected function casts(): array
    {
        return ['category' => NetworkCategory::class, 'length_m' => 'decimal:2'];
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(NetworkOption::class, 'kind_id');
    }

    public function colour(): BelongsTo
    {
        return $this->belongsTo(NetworkOption::class, 'colour_id');
    }

    public function connector(): BelongsTo
    {
        return $this->belongsTo(NetworkOption::class, 'connector_id');
    }

    public function speed(): BelongsTo
    {
        return $this->belongsTo(NetworkOption::class, 'speed_id');
    }

    public function reach(): BelongsTo
    {
        return $this->belongsTo(NetworkOption::class, 'reach_id');
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(NetworkStock::class);
    }

    /** Optics only: each optic of this type, by serial. */
    public function units(): HasMany
    {
        return $this->hasMany(OpticUnit::class);
    }

    /** The address of an optic type's page: "sfp-1g-rj45-100-m-generic". */
    public function slug(): string
    {
        return Str::slug($this->label());
    }

    /** "2.5m", "10m" */
    public function lengthLabel(): ?string
    {
        return $this->length_m === null ? null : rtrim(rtrim((string) $this->length_m, '0'), '.').'m';
    }

    /**
     * The row label under its group heading: "2m · Grey · RJ45" for a cable;
     * speed and reach joined the way optics are labelled, "10G-LR", for an optic.
     */
    public function detail(): string
    {
        return $this->category === NetworkCategory::Cable
            ? collect([$this->lengthLabel(), $this->colour?->name, $this->connector?->name])->filter()->join(' · ')
            : collect([$this->speed?->name, $this->reach?->name])->filter()->join('-');
    }

    public function vendorName(): string
    {
        return $this->manufacturer?->name ?? 'Generic';
    }

    /** The full name, for history and messages: "Cat6a · 2m · Grey · RJ45", "SFP+ 10G-LR Finisar". */
    public function label(): string
    {
        return $this->category === NetworkCategory::Cable
            ? $this->kind->name.' · '.$this->detail()
            : $this->kind->name.' '.$this->detail().' '.$this->vendorName();
    }

    /** Kind, then length (cables) or speed (optics), then the rest of the label, for natural sorting. */
    public function sortKey(): string
    {
        return implode("\t", [$this->kind->name, sprintf('%09.2f', (float) $this->length_m), $this->speed?->name, $this->detail()]);
    }

    /** Fields that make a part distinct; two parts may not share all of them. */
    public function identity(): array
    {
        return $this->category === NetworkCategory::Cable
            ? ['kind_id' => $this->kind_id, 'length_m' => $this->length_m, 'colour_id' => $this->colour_id, 'connector_id' => $this->connector_id]
            : ['kind_id' => $this->kind_id, 'speed_id' => $this->speed_id, 'reach_id' => $this->reach_id, 'manufacturer_id' => $this->manufacturer_id];
    }
}
