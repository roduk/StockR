// The app's own confirmation dialog, used instead of the browser's confirm().
//
//   ask({ title, message, action, tone }) resolves true or false.
//
// wire:confirm="Message" on a Livewire button opens it too (see
// confirmLivewire below). Optional attributes on the same element:
//   data-confirm-title   the heading, "Are you sure?" by default
//   data-confirm-action  the confirm button's label, "Confirm" by default
//   data-confirm-tone    "danger" for a red confirm button
//
// The dialog is a native <dialog>, so the browser traps focus, Escape
// cancels and focus returns to the button that opened it.

let dialog = null;
let settle = null;

function build() {
    dialog = document.createElement('dialog');
    dialog.className = 'dialog dialog-confirm';
    dialog.setAttribute('aria-labelledby', 'confirm-title');
    dialog.setAttribute('aria-describedby', 'confirm-message');
    dialog.innerHTML = `
        <div class="dialog-header"><h2 class="dialog-title" id="confirm-title"></h2></div>
        <div class="dialog-body"><p class="confirm-message" id="confirm-message"></p></div>
        <div class="dialog-actions">
            <span class="key-hint">Ctrl+Enter</span>
            <button class="button button-secondary" type="button" data-answer="no">Cancel</button>
            <button class="button" type="button" data-answer="yes"></button>
        </div>`;

    dialog.addEventListener('click', (event) => {
        const answer = event.target.closest('[data-answer]')?.dataset.answer;

        if (answer) {
            finish(answer === 'yes');
        } else if (event.target === dialog) {
            // A click on the backdrop is a no.
            finish(false);
        }
    });

    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish(false);
    });

    document.body.append(dialog);
}

function finish(answer) {
    if (dialog.open) dialog.close();
    settle?.(answer);
    settle = null;
}

export function ask({ title = 'Are you sure?', message = '', action = 'Confirm', tone = 'primary' } = {}) {
    // A page swap (wire:navigate) replaces the body, so build again when needed.
    if (!dialog || !dialog.isConnected) build();
    if (settle) finish(false);

    dialog.querySelector('#confirm-title').textContent = title;
    dialog.querySelector('#confirm-message').textContent = message;

    const yes = dialog.querySelector('[data-answer="yes"]');
    yes.textContent = action;
    yes.className = `button ${tone === 'danger' ? 'button-danger' : 'button-primary'}`;

    dialog.showModal();
    // Destructive answers never get the default focus.
    dialog.querySelector(tone === 'danger' ? '[data-answer="no"]' : '[data-answer="yes"]').focus();

    return new Promise((resolve) => (settle = resolve));
}

// Livewire's wire:confirm calls window.confirm(). Its directive stores the
// check on the element as __livewire_confirm; this replaces it, after
// Livewire's own handler has run, with one that opens the dialog above.
export function confirmLivewire(Livewire) {
    Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm') return;

        const message = (directive.expression || 'Are you sure?').replaceAll('\\n', '\n');

        el.__livewire_confirm = (action, instead) => {
            // Stop the click now; run the action later if the answer is yes.
            instead();

            ask({
                title: el.dataset.confirmTitle,
                message,
                action: el.dataset.confirmAction,
                tone: el.dataset.confirmTone,
            }).then((yes) => yes && action());
        };
    });
}
