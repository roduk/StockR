// Small things that make the whole app feel steadier, wired once.

// "/" jumps to the search box, as on most sites, unless you are typing.
document.addEventListener('keydown', (event) => {
    const typing = event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable]');

    if (event.key === '/' && !typing && !event.metaKey && !event.ctrlKey && !event.altKey) {
        const search = document.getElementById('topbar-search');

        if (search) {
            event.preventDefault();
            search.focus();
            search.select();
        }
    }
});

// Ctrl+Enter (or Cmd+Enter) saves. In an open dialog it presses the dialog's
// main button; on a page it presses the button marked data-save-shortcut, or
// submits the form being typed in. Dialog buttons show the keys (app.scss),
// written the Mac way on a Mac. wire:navigate swaps the page's root element,
// so set it again after each visit.
const macKeys = () => {
    if (/mac|iphone|ipad/i.test(navigator.userAgentData?.platform ?? navigator.platform)) {
        document.documentElement.style.setProperty('--save-keys', '"⌘↵"');
    }
};

macKeys();
document.addEventListener('livewire:navigated', macKeys);

const visible = (element) => element && !element.disabled && element.getAttribute('aria-disabled') !== 'true' && element.getClientRects().length > 0;

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || !(event.ctrlKey || event.metaKey) || event.isComposing || event.altKey) return;

    const dialogs = [...document.querySelectorAll('dialog[open]')];
    const scope = dialogs.at(-1);
    let target = null;

    if (scope) {
        target = [...scope.querySelectorAll('[data-save-shortcut], [data-answer="yes"], .dialog-actions .button-primary, .dialog-actions .button-danger')].find(visible);
    } else {
        target = [...document.querySelectorAll('[data-save-shortcut]')].find(visible);

        if (!target) {
            const form = event.target instanceof Element ? event.target.closest('form') : null;
            target = form ? [...form.querySelectorAll('button[type=submit], button:not([type])')].find(visible) ?? null : null;
        }
    }

    if (!target) return;

    event.preventDefault();
    // Let wire:model.blur and change listeners see the field's latest value first.
    if (event.target instanceof HTMLElement && event.target.matches('input, textarea, select')) {
        event.target.dispatchEvent(new Event('change', { bubbles: true }));
    }
    target.click();
});

// A scroll wheel over a focused number box would quietly change a count.
// Let the page scroll instead.
document.addEventListener('wheel', (event) => {
    if (event.target.matches?.('input[type=number]') && event.target === document.activeElement) {
        event.target.blur();
    }
}, { passive: true });
