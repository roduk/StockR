import '@fontsource/poppins/400.css';
import '@fontsource/poppins/500.css';
import '@fontsource/poppins/600.css';
import '@fontsource/ubuntu-mono/400.css';
import '@fontsource/ubuntu-mono/700.css';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import menu from './menu';
import dialog from './dialog';
import scanner from './scanner';
import codeEntry from './code-entry';
import passwordStrength from './password-strength';
import draft, { clearDrafts } from './draft';
import quickSearch from './quick-search';
import placePicker from './place-picker';
import pastePhotos from './paste-photos';
import toasts from './toasts';
import { ask, confirmLivewire } from './confirm';
import reportFailures from './failures';
import './shortcuts';
import './tables';

Alpine.data('menu', menu);
Alpine.data('dialog', dialog);
Alpine.data('scanner', scanner);
Alpine.data('codeEntry', codeEntry);
Alpine.data('passwordStrength', passwordStrength);
Alpine.data('draft', draft);
Alpine.data('quickSearch', quickSearch);
Alpine.data('placePicker', placePicker);
Alpine.data('pastePhotos', pastePhotos);
Alpine.data('toasts', toasts);
// $confirm({ title, message, action, tone }) in Alpine resolves true or false.
Alpine.magic('confirm', () => ask);
confirmLivewire(Livewire);
reportFailures(Livewire);
window.clearDrafts = clearDrafts;
window.toast = (message, tone = 'good') => window.dispatchEvent(new CustomEvent('toast', { detail: { message, tone } }));

Livewire.start();
