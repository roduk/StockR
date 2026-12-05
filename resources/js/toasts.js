// Toasts: short notices at the bottom centre of the screen.
//
// Livewire components send them with $this->toast() (see the Toasts trait),
// which arrives here as a "toast" window event. The same toast is kept in the
// session so it survives a redirect; the layout hands that copy over on page
// load, and an id already shown is skipped, so nothing shows twice.
import { ask } from './confirm';

const shown = new Set();
const LIFETIME = { good: 5000, info: 6000, error: 9000 };

export default (initial = null) => ({
    toasts: [],

    init() {
        if (initial) this.push(initial);
        this.onToast = (event) => this.push(event.detail);
        window.addEventListener('toast', this.onToast);
    },

    destroy() {
        window.removeEventListener('toast', this.onToast);
    },

    push(detail) {
        // Livewire sends named arguments as an object; a plain string works too.
        const toast = typeof detail === 'string' ? { message: detail } : { ...(Array.isArray(detail) ? detail[0] : detail) };

        if (!toast.message) return;

        toast.id ??= `${Date.now()}-${Math.random()}`;
        toast.tone ??= 'good';

        if (shown.has(toast.id)) return;
        shown.add(toast.id);

        // An action only works while the component that sent it is on the page.
        if (toast.action && !window.Livewire?.find(toast.action.component)) toast.action = null;

        this.toasts.push(toast);
        if (this.toasts.length > 3) this.toasts.shift();
        this.schedule(toast);
    },

    schedule(toast, wait = LIFETIME[toast.tone] ?? 5000) {
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => this.dismiss(toast.id), wait);
    },

    // Hovering or focusing a toast holds it on screen.
    hold(toast) {
        clearTimeout(toast.timer);
    },

    release(toast) {
        this.schedule(toast, 3000);
    },

    dismiss(id) {
        this.toasts = this.toasts.filter((toast) => toast.id !== id);
    },

    async act(toast) {
        const { action } = toast;
        this.hold(toast);

        const confirmed = !action.confirm || (await ask({ title: action.title, message: action.confirm, action: action.label }));

        if (!confirmed) {
            this.release(toast);

            return;
        }

        this.dismiss(toast.id);
        window.Livewire.find(action.component)?.call(action.method);
    },
});
