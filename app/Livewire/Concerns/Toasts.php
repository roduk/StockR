<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Str;

/**
 * Notices shown as a toast at the bottom of the screen. The toast is sent
 * to the page now and also kept in the session, so it still shows when the
 * action ends in a redirect. Livewire drops the session copy when there is
 * no redirect, and the page skips a toast it has already shown.
 */
trait Toasts
{
    /**
     * @param  'good'|'error'|'info'  $tone
     * @param  array{label: string, method: string, confirm?: string, title?: string}|null  $action  a button that calls a method on this component
     */
    public function toast(string $message, string $tone = 'good', ?array $action = null): void
    {
        $toast = array_filter([
            'id' => (string) Str::uuid(),
            'message' => $message,
            'tone' => $tone,
            'action' => $action ? [...$action, 'component' => $this->getId()] : null,
        ]);

        $this->dispatch('toast', ...$toast);
        session()->flash('toast', $toast);
    }
}
