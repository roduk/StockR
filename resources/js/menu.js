// Disclosure dropdown: opens on click or Enter/Space, closes on Escape,
// outside click, scroll, or choosing an item. Arrow keys move between items.
// The panel is placed with fixed coordinates so a scrolling table cannot clip it.
export default () => ({
    open: false,

    init() {
        this.onResize = () => this.close(false);
        this.onScroll = (event) => {
            if (!this.$refs.panel?.contains(event.target)) this.close(false);
        };
        window.addEventListener('resize', this.onResize);
        window.addEventListener('scroll', this.onScroll, true);
    },

    destroy() {
        window.removeEventListener('resize', this.onResize);
        window.removeEventListener('scroll', this.onScroll, true);
    },

    toggle() {
        this.open ? this.close() : this.show();
    },

    show() {
        this.open = true;
        this.$nextTick(() => {
            this.place();
            this.items()[0]?.focus();
        });
    },

    place() {
        const trigger = this.$refs.trigger.getBoundingClientRect();
        const panel = this.$refs.panel;
        const alignEnd = panel.dataset.align === 'end';
        const width = panel.offsetWidth;
        const below = window.innerHeight - trigger.bottom;
        const openUp = below < Math.min(panel.offsetHeight, 320) + 12 && trigger.top > below;

        let left = alignEnd ? trigger.right - width : trigger.left;
        left = Math.max(8, Math.min(left, window.innerWidth - width - 8));

        panel.style.left = `${left}px`;
        panel.style.top = openUp ? 'auto' : `${trigger.bottom + 4}px`;
        panel.style.bottom = openUp ? `${window.innerHeight - trigger.top + 4}px` : 'auto';
    },

    close(returnFocus = true) {
        if (!this.open) return;
        this.open = false;
        if (returnFocus) this.$refs.trigger?.focus();
    },

    items() {
        return [...this.$refs.panel.querySelectorAll('[role="menuitem"], [role="menuitemradio"]')];
    },

    move(step) {
        const items = this.items();
        const index = items.indexOf(document.activeElement);
        items[(index + step + items.length) % items.length]?.focus();
    },
});
