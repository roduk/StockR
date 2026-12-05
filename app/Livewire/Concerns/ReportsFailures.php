<?php

namespace App\Livewire\Concerns;

use App\Support\Problems;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Nothing fails quietly. An unexpected exception during an update is
 * reported and shown as an error toast instead of a broken screen, and any
 * problem noted along the way (App\Support\Problems, for example an alert
 * email that would not send) is shown the same way. Validation, permission
 * and not-found errors keep their normal handling.
 */
trait ReportsFailures
{
    public function exception(Throwable $e, callable $stopPropagation): void
    {
        if ($e instanceof ValidationException || $e instanceof AuthorizationException || $e instanceof HttpException || $e instanceof ModelNotFoundException) {
            return;
        }

        report($e);
        $this->failureToast('Something failed on our side and nothing was saved. Try again; if it keeps happening, tell an admin.');
        $stopPropagation();
    }

    /** Runs before each render, after the action, while toasts can still be sent. */
    public function renderingReportsFailures(): void
    {
        foreach (app(Problems::class)->pull() as $message) {
            $this->failureToast($message);
        }
    }

    /** An action that redirects skips rendering; the next page shows the problem instead. */
    public function dehydrateReportsFailures(): void
    {
        if ($message = collect(app(Problems::class)->pull())->join(' ')) {
            session()->flash('toast', ['id' => (string) Str::uuid(), 'message' => $message, 'tone' => 'error']);
        }
    }

    private function failureToast(string $message): void
    {
        $toast = ['id' => (string) Str::uuid(), 'message' => $message, 'tone' => 'error'];
        $this->dispatch('toast', ...$toast);
        session()->flash('toast', $toast);
    }
}
