<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\User;
use App\Search\MeilisearchEngine;
use App\Support\Features;
use App\Support\Problems;
use App\Support\Settings;
use App\Support\StockQueries;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;
use Meilisearch\Client as MeilisearchClient;
use Symfony\Component\Mime\Address;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One list of non-fatal problems per request; see ReportsFailures.
        $this->app->scoped(Problems::class);
    }

    public function boot(): void
    {
        // Search must never be the reason a part fails to save.
        $this->app->make(EngineManager::class)->extend('meilisearch', fn ($app) => new MeilisearchEngine(
            $app->make(MeilisearchClient::class),
            config('scout.soft_delete', false),
            config('scout.meilisearch', []),
        ));

        foreach (array_keys(Role::permissions()) as $permission) {
            Gate::define($permission, fn (User $user) => $user->isActive() && $user->role->can($permission));
        }

        // 240 API requests a minute for each key.
        RateLimiter::for('api', function (Request $request) {
            $key = $request->attributes->get('apiKey');

            return Limit::perMinute(240)->by($key instanceof ApiKey ? 'key-'.$key->id : 'ip-'.$request->ip());
        });

        // @barcodes ... @endbarcodes: shown only while STOCKR_BARCODES is on.
        Blade::if('barcodes', fn () => Features::barcodes());
        View::composer('*', fn ($view) => $view->with('scanning', Features::barcodes()));

        // @tags ... @endtags: shown only while STOCKR_TAGS is on.
        Blade::if('tags', fn () => Features::tags());

        // Sender name, reply-to address and footer come from the Settings page.
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $from = $event->message->getFrom()[0] ?? null;

            if ($from) {
                $event->message->from(new Address($from->getAddress(), Settings::get('mail_from_name')));
            }

            if ($replyTo = Settings::get('mail_reply_to')) {
                $event->message->replyTo($replyTo);
            }
        });

        View::composer('layouts.app', function ($view) {
            $site = auth()->user()?->workingSite();

            $view->with([
                'currentSite' => $site,
                'lowStockCount' => $site ? StockQueries::lowStockCount($site) : 0,
            ]);
        });
    }
}
