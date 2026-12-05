// What the page does when a Livewire request goes wrong, so nothing fails
// quietly and the browser's own confirm() is never used.
//
//   419 (session expired)  the app's dialog offers to reload
//   empty reply            the same
//   server error           an error toast; with APP_DEBUG on, Livewire's
//                          own error page stays, since it shows the cause
//   no connection          an error toast
import { ask } from './confirm';

const debug = () => document.querySelector('meta[name="stockr-debug"]')?.content === '1';

function toast(message) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message, tone: 'error' } }));
}

let expired = false;

async function offerReload(title, message) {
    if (expired) return;
    expired = true;

    const yes = await ask({ title, message, action: 'Reload' });
    expired = false;
    if (yes) window.location.reload();
}

export default function reportFailures(Livewire) {
    Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response, body, preventDefault }) => {
            if (response.aborted) return;

            if (response.status === 419) {
                preventDefault();
                offerReload('This page has expired', 'You were away for a while, so the page needs a reload before it can save. Anything not saved yet stays in this browser as a draft where the form keeps one.');
                return;
            }

            if (response.ok && (body ?? '').trim() === '') {
                preventDefault();
                offerReload('No reply from StockR', 'The server sent back an empty reply. Reload the page and try again.');
                return;
            }

            if (debug()) return;

            preventDefault();
            toast(
                response.status === 403
                    ? 'You do not have permission to do that.'
                    : response.status === 404
                      ? 'That is no longer there. It may have been deleted; reload to see the latest.'
                      : 'Something failed on our side and it may not have saved. Try again; if it keeps happening, tell an admin.',
            );
        });

        onFailure(() => toast('Could not reach StockR. Check your connection, then try again.'));
    });
}
