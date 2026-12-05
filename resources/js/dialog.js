// Native <dialog> driven by a Livewire boolean. The browser supplies the
// focus trap, Escape and returning focus on close; closing writes false back
// to Livewire.
//
// Also: a click on the backdrop closes it (only a click that starts and ends
// outside, so dragging a text selection out of a field never does), and
// Enter in a single-line field presses the dialog's main button, as it would
// in a form.
export default (property) => ({
    init() {
        const dialog = this.$el;
        const sync = (open) => {
            if (open && !dialog.open) dialog.showModal();
            if (!open && dialog.open) dialog.close();
        };

        sync(this.$wire.get(property));
        this.$wire.$watch(property, sync);

        dialog.addEventListener('close', () => {
            if (this.$wire.get(property)) this.$wire.set(property, false);
        });

        const outside = (event) => {
            const box = dialog.getBoundingClientRect();
            return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
        };

        let pressedOutside = false;
        dialog.addEventListener('pointerdown', (event) => (pressedOutside = event.target === dialog && outside(event)));
        dialog.addEventListener('click', (event) => {
            if (pressedOutside && event.target === dialog && outside(event)) dialog.close();
            pressedOutside = false;
        });

        dialog.addEventListener('keydown', (event) => {
            const field = event.target;
            const singleLine = field.matches('input:not([type=checkbox]):not([type=radio]):not([type=file])');

            if (event.key !== 'Enter' || event.isComposing || !singleLine || field.form) return;

            const primary = dialog.querySelector('.dialog-actions .button-primary:not([disabled])');
            if (primary) {
                event.preventDefault();
                field.dispatchEvent(new Event('change', { bubbles: true }));
                primary.click();
            }
        });
    },
});
