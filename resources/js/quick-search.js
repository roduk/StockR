// Keyboard for the top bar's search results: arrows move through them,
// Enter opens the highlighted part (or, with none highlighted, the full
// Items list), Escape closes the list and then clears the box.
export default () => ({
    open: false,
    active: -1,

    options() {
        return [...this.$root.querySelectorAll('.quick-result')];
    },

    step(by) {
        const options = this.options();
        if (!options.length) return;
        this.open = true;
        this.active = (this.active + by + options.length) % options.length;
        options[this.active].scrollIntoView({ block: 'nearest' });
    },

    choose(event) {
        const option = this.options()[this.active];
        if (this.open && option) {
            event.preventDefault();
            option.click();
        }
    },

    close() {
        if (this.open) {
            this.open = false;
            this.active = -1;
        } else {
            this.$wire.set('term', '');
        }
    },
});
