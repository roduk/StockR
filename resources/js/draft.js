// Keeps unsaved work in this browser so a refresh, a closed tab or an expired
// session does not lose it. The page's Livewire component names the fields to
// keep; they are written to localStorage as they change and offered back on
// the next visit. The component clears the draft once the work is saved.

const PREFIX = 'stockr:draft:';
// How long a draft is kept, in days, from the Settings page (14 by default).
const MAX_AGE = (Number(document.querySelector('meta[name="stockr-draft-days"]')?.content) || 14) * 24 * 60 * 60 * 1000;

const read = (key) => {
    try {
        const saved = JSON.parse(localStorage.getItem(PREFIX + key));
        return saved && Date.now() - saved.at < MAX_AGE ? saved : null;
    } catch {
        return null;
    }
};

const write = (key, value) => {
    try {
        value === null ? localStorage.removeItem(PREFIX + key) : localStorage.setItem(PREFIX + key, JSON.stringify(value));
    } catch {
        // Private windows and full storage refuse writes; the page still works.
    }
};

/** Removes every draft in this browser, used when someone signs out. */
export const clearDrafts = () => {
    try {
        Object.keys(localStorage).filter((key) => key.startsWith(PREFIX)).forEach((key) => localStorage.removeItem(key));
    } catch {
        //
    }
};

export default (key, fields) => ({
    savedAt: null,
    restoredAt: null,
    now: Date.now(),

    init() {
        // How the page started; work that matches it is not worth keeping.
        this.initial = JSON.stringify(this.snapshot());
        const saved = read(key);

        if (saved && JSON.stringify(saved.data) !== this.initial) {
            this.restoredAt = saved.at;
            this.savedAt = saved.at;
            this.$wire.restoreDraft(saved.data);
        }

        // Typing updates $wire straight away; server responses arrive through $watch.
        this.$root.addEventListener('input', () => this.queue());
        this.$root.addEventListener('change', () => this.queue());
        fields.forEach((field) => this.$wire.$watch(field, () => this.queue()));
        // Window listeners go when the page does: with wire:navigate the window
        // outlives the page, and a stale listener could write an old draft back.
        this.onLeave = () => this.store();
        this.onClear = (event) => {
            if (event.detail.key === key) this.forget();
        };
        window.addEventListener('pagehide', this.onLeave);
        window.addEventListener('draft-clear', this.onClear);

        this.clock = setInterval(() => (this.now = Date.now()), 15000);
    },

    destroy() {
        clearInterval(this.clock);
        this.store();
        window.removeEventListener('pagehide', this.onLeave);
        window.removeEventListener('draft-clear', this.onClear);
    },

    snapshot() {
        return Object.fromEntries(fields.map((field) => [field, JSON.parse(JSON.stringify(this.$wire[field] ?? null))]));
    },

    queue() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.store(), 300);
    },

    store() {
        const data = this.snapshot();

        if (JSON.stringify(data) === this.initial) {
            write(key, null);
            this.savedAt = null;
            return;
        }

        this.savedAt = Date.now();
        write(key, { at: this.savedAt, data });
    },

    forget() {
        // What is on screen now is saved, so it becomes the new starting point:
        // a later write, even on the way out of the page, keeps nothing.
        this.initial = JSON.stringify(this.snapshot());
        clearTimeout(this.timer);
        write(key, null);
        this.savedAt = null;
        this.restoredAt = null;
    },

    /** Drops the kept work and reloads the page as the server has it. */
    discard() {
        this.forget();
        this.$wire.discardDraft();
    },

    ago(timestamp) {
        const minutes = Math.round((this.now - timestamp) / 60000);
        if (minutes < 1) return 'just now';
        if (minutes < 60) return `${minutes} minute${minutes === 1 ? '' : 's'} ago`;
        const date = new Date(timestamp);
        const sameDay = date.toDateString() === new Date(this.now).toDateString();
        return sameDay
            ? `at ${date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
            : `on ${date.toLocaleDateString([], { day: 'numeric', month: 'short' })} at ${date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`;
    },

    get savedLabel() {
        return this.savedAt ? `Draft kept on this device ${this.ago(this.savedAt)}` : '';
    },
});
