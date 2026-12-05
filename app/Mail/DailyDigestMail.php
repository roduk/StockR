<?php

namespace App\Mail;

use App\Enums\MovementType;
use App\Models\Movement;
use App\Models\Site;
use App\Support\StockQueries;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The 07:00 summary of the previous day at one site. */
class DailyDigestMail extends Mailable
{
    private ?array $data = null;

    public function __construct(public Site $site, public ?Carbon $day = null)
    {
        $this->day ??= today()->subDay();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->data()['subjectLine']);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.daily-digest', with: $this->data());
    }

    private function data(): array
    {
        if ($this->data) {
            return $this->data;
        }

        $movements = Movement::with('item')->where('site_id', $this->site->id)
            ->whereBetween('created_at', [$this->day->copy()->startOfDay(), $this->day->copy()->endOfDay()])
            ->get();
        $in = $movements->where('type', MovementType::In);
        $out = $movements->where('type', MovementType::Out);
        $low = StockQueries::lowQuery($this->site)->get()
            ->sortBy(fn ($level) => [$level->on_hand > 0 ? 1 : 0, $level->item->name])
            ->values();
        $zero = $low->filter->isZero()->count();

        $notes = collect();
        foreach ($this->site->rooms()->with('shelves')->get() as $room) {
            $counted = $room->lastCountedAt();
            if (! $counted || $counted->diffInDays(now()) > $this->site->count_interval_days) {
                $notes->push($room->name.($counted ? " hasn't had a stock check for ".(int) $counted->diffInDays(now()).' days.' : ' has never had a stock check.'));
            }
        }
        foreach ($movements->where('type', MovementType::Reversal) as $reversal) {
            $notes->push($reversal->actorShortName().' undid '.Str::after($reversal->reference, 'Undoes ').' ('.abs($reversal->quantity).' '.Str::plural('unit', abs($reversal->quantity)).' of '.$reversal->item->name.').');
        }

        $unitsIn = $in->sum('quantity');
        $unitsOut = -$out->sum('quantity');

        return $this->data = [
            'site' => $this->site,
            'day' => $this->day,
            'subjectLine' => $this->site->name.' · '.$this->day->format('j F').": {$unitsIn} in, {$unitsOut} out, {$low->count()} low",
            'preheader' => $zero.' '.Str::plural('item', $zero).' out of stock'.($notes->isNotEmpty() ? ' · '.Str::lower(Str::before($notes->first(), '.')) : ''),
            'skuCount' => $this->site->stockLevels()->count(),
            'unitsIn' => $unitsIn,
            'unitsOut' => $unitsOut,
            'low' => $low,
            'zero' => $zero,
            'notes' => $notes,
        ];
    }
}
