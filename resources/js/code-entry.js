// Six single-digit boxes that behave like one field: typing advances,
// Backspace steps back, and pasting a whole code fills every box.
export default () => ({
    digits: ['', '', '', '', '', ''],

    get code() {
        return this.digits.join('');
    },

    boxes() {
        return [...this.$root.querySelectorAll("[data-digit]")];
    },

    typed(index, event) {
        const value = event.target.value.replace(/\D/g, '');

        if (value.length > 1) {
            this.fill(value, index);
            return;
        }

        this.digits[index] = value;
        if (value && index < 5) this.boxes()[index + 1].focus();
        if (this.code.length === 6) this.$nextTick(() => this.$refs.form.requestSubmit());
    },

    back(index, event) {
        if (!this.digits[index] && index > 0) {
            event.preventDefault();
            this.digits[index - 1] = '';
            this.boxes()[index - 1].focus();
        }
    },

    pasted(event) {
        event.preventDefault();
        this.fill((event.clipboardData?.getData('text') ?? '').replace(/\D/g, ''), 0);
    },

    fill(value, start) {
        [...value.slice(0, 6 - start)].forEach((digit, offset) => (this.digits[start + offset] = digit));
        const next = Math.min(start + value.length, 5);
        this.boxes()[next].focus();
        if (this.code.length === 6) this.$nextTick(() => this.$refs.form.requestSubmit());
    },
});
