<?php

namespace App\Http\Controllers;

use App\Mail\DailyDigestMail;
use App\Mail\InviteMail;
use App\Mail\OutOfStockMail;
use App\Models\Invitation;
use App\Models\StockLevel;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Http\Request;

/** Local-only previews of each email, rendered with the current data. */
class MailPreviewController extends Controller
{
    public function __invoke(Request $request, string $mail)
    {
        $user = $request->user();
        $site = $user->workingSite();

        return match ($mail) {
            'invite' => (new InviteMail(Invitation::with('inviter')->latest()->firstOrFail(), 'preview-token'))->render(),
            'password-reset' => (new ResetPasswordNotification('preview-token'))->toMail($user)->render(),
            'out-of-stock' => (new OutOfStockMail(
                StockLevel::with(['item.type', 'site', 'room', 'shelf.room', 'container'])->where('site_id', $site->id)->orderBy('on_hand')->firstOrFail(),
                $user,
            ))->render(),
            'daily-digest' => (new DailyDigestMail($site))->render(),
            default => abort(404),
        };
    }
}
