// Pasting an image anywhere on the item form (new or edit) adds it to the
// form's new photos; it is saved with the item. Only the form uses this.
// Text pasted into a field is left alone.
export default (property, multiple = true) => ({
    uploading: false,

    init() {
        this.onPaste = (event) => this.paste(event);
        window.addEventListener('paste', this.onPaste);
    },

    destroy() {
        window.removeEventListener('paste', this.onPaste);
    },

    paste(event) {
        const data = event.clipboardData;

        if (!data) {
            return;
        }

        if (event.target.closest?.('input, textarea, [contenteditable]') && data.types.includes('text/plain')) {
            return;
        }

        const files = [...data.items]
            .filter((item) => item.kind === 'file' && item.type.startsWith('image/'))
            .map((item) => item.getAsFile())
            .filter(Boolean);

        if (!files.length) {
            return;
        }

        event.preventDefault();
        this.uploading = true;
        const done = () => {
            this.uploading = false;
        };

        if (multiple) {
            this.$wire.uploadMultiple(property, files, done, done, () => {}, done);
        } else {
            this.$wire.upload(property, files[0], done, done, () => {}, done);
        }
    },
});
