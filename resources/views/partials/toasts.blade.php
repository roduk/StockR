{{-- Toasts at the bottom centre; see resources/js/toasts.js and the Toasts trait. --}}
<div class="toast-region" x-data="toasts(@js(session('toast')))" aria-live="polite">
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast" :data-tone="toast.tone" :role="toast.tone === 'error' ? 'alert' : 'status'"
             x-transition:enter="toast-enter" x-transition:enter-start="toast-from" x-transition:leave="toast-leave" x-transition:leave-end="toast-from"
             @mouseenter="hold(toast)" @mouseleave="release(toast)" @focusin="hold(toast)" @focusout="release(toast)">
            <span class="toast-icon" x-show="toast.tone === 'good'"><x-icon name="check" size="small" /></span>
            <span class="toast-icon" x-show="toast.tone === 'error'"><x-icon name="low-stock" size="small" /></span>
            <span class="toast-icon" x-show="toast.tone === 'info'"><x-icon name="info" size="small" /></span>
            <span class="toast-message" x-text="toast.message"></span>
            <template x-if="toast.action">
                <button class="button button-ghost button-small toast-action" type="button" @click="act(toast)" x-text="toast.action.label"></button>
            </template>
            <button class="button button-quiet button-icon toast-close" type="button" @click="dismiss(toast.id)" aria-label="Dismiss">
                <x-icon name="close" size="small" />
            </button>
        </div>
    </template>
</div>
