<?php

namespace App\Mail;

use App\Models\Movement;
use App\Models\StockLevel;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OutOfStockMail extends Mailable
{
    public function __construct(public StockLevel $level, public User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.out-of-stock', with: [
            'subjectLine' => $this->subjectLine(),
            'last' => Movement::where('stock_level_id', $this->level->id)->where('quantity', '<', 0)->latest('created_at')->first(),
            'elsewhere' => StockLevel::with('site')->where('item_id', $this->level->item_id)->where('site_id', '!=', $this->level->site_id)->where('on_hand', '>', 0)->orderByDesc('on_hand')->first(),
        ]);
    }

    private function subjectLine(): string
    {
        return 'Out of stock: '.$this->level->item->name.' · '.$this->level->site->name;
    }
}
