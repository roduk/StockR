<?php

namespace App\Console\Commands;

use App\Mail\DailyDigestMail;
use App\Models\Site;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Signature('stockr:digest {--site= : Send now for one site id, ignoring its scheduled time}')]
#[Description("Email each site's daily digest at the time set in its alert rules")]
class SendDailyDigests extends Command
{
    public function handle(): int
    {
        $sites = $this->option('site')
            ? Site::whereKey($this->option('site'))->get()
            : (Settings::get('digests_enabled') ? Site::where('digest_enabled', true)->where('digest_time', now()->format('H:i'))->get() : collect());

        $failed = 0;

        foreach ($sites as $site) {
            $recipients = $site->alertRecipients();
            $sent = 0;

            // One bad address or mail fault must not stop the other summaries.
            foreach ($recipients as $recipient) {
                try {
                    Mail::to($recipient)->send(new DailyDigestMail($site));
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                    $this->error("{$site->name}: could not send to {$recipient->email}: {$e->getMessage()}");
                }
            }

            $this->info("{$site->name}: sent to {$sent} of {$recipients->count()}.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
