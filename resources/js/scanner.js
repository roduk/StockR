// The full-screen scanner (resources/views/livewire/scan-overlay.blade.php).
//
// Reading: the browser's own BarcodeDetector where it has one (Chrome on
// Android); everywhere else, iPhone Safari and Firefox included, the same API
// from the barcode-detector package, which decodes with ZXing in WebAssembly.
// The .wasm file is bundled by Vite, so nothing loads from a CDN.
//
// Where a code goes: a page with its own scan box marks it data-scan-target
// (check in and out, stock checks). The code is typed into that box and
// submitted, as a handheld scanner would. data-scan-target="keep" keeps the
// camera open for the next code; any other value closes it. With no target
// the overlay looks the code up itself and shows what it found.
import { BarcodeDetector as Ponyfill, prepareZXingModule } from 'barcode-detector/ponyfill';
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';

prepareZXingModule({
    overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) },
});

// Labels StockR prints are Code 128; makers' boxes carry EAN, UPC and QR.
const FORMATS = ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'data_matrix'];

async function makeDetector() {
    if ('BarcodeDetector' in window) {
        try {
            const supported = await window.BarcodeDetector.getSupportedFormats();
            const formats = FORMATS.filter((format) => supported.includes(format));
            if (formats.includes('code_128')) return new window.BarcodeDetector({ formats });
        } catch {
            // Fall through to the bundled reader.
        }
    }

    return new Ponyfill({ formats: FORMATS });
}

function visible(el) {
    return el.isConnected && !el.disabled && el.getClientRects().length > 0;
}

export default () => ({
    status: 'idle',
    stream: null,
    detector: null,
    busy: false,
    last: { code: null, at: 0 },
    target: null,
    fed: null,

    async open() {
        this.target = [...document.querySelectorAll('[data-scan-target]')].find(visible) ?? null;
        this.fed = null;
        this.$wire.clear();
        this.$refs.dialog.showModal();
        await this.start();
    },

    close() {
        this.$refs.dialog.close();
    },

    async start() {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            this.status = 'insecure';
            return;
        }

        this.status = 'starting';

        try {
            this.detector ??= await makeDetector();
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false,
            });
            // Closed while the camera was still starting.
            if (!this.$refs.dialog.open) return this.stop();

            this.$refs.video.srcObject = this.stream;
            await this.$refs.video.play();
            this.status = 'live';
            this.loop();
        } catch (error) {
            this.stop();
            this.status = error?.name === 'NotAllowedError' || error?.name === 'SecurityError' ? 'denied' : 'unavailable';
        }
    },

    stop() {
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        if (this.$refs.video) this.$refs.video.srcObject = null;
        if (this.status === 'live' || this.status === 'starting') this.status = 'idle';
    },

    async loop() {
        if (this.status !== 'live') return;

        if (!this.busy && this.$refs.video.readyState >= 2) {
            this.busy = true;
            try {
                const [found] = await this.detector.detect(this.$refs.video);
                if (found?.rawValue) await this.read(found.rawValue.trim());
            } catch {
                // A frame that cannot be read is skipped; the next one is tried.
            }
            this.busy = false;
        }

        // About eight reads a second is plenty and spares the phone's battery.
        setTimeout(() => requestAnimationFrame(() => this.loop()), 120);
    },

    async read(code) {
        // The same label held in view is read once, not every frame.
        const now = Date.now();
        if (!code || (code === this.last.code && now - this.last.at < 2500)) return;
        this.last = { code, at: now };
        navigator.vibrate?.(40);

        if (this.target && this.target.isConnected) {
            this.feed(this.target, code);
            if (this.target.dataset.scanTarget !== 'keep') this.close();
            return;
        }

        await this.$wire.lookup(code);
    },

    typed() {
        const code = this.$refs.typed.value.trim();
        if (!code) return;

        if (this.target && this.target.isConnected) {
            this.$refs.typed.value = '';
            this.$wire.code = '';
            this.feed(this.target, code);
            if (this.target.dataset.scanTarget !== 'keep') this.close();
            return;
        }

        this.$wire.submitCode();
    },

    // Types the code into the page's box and presses Enter, like a handheld scanner.
    feed(input, code) {
        this.fed = code;
        input.value = code;
        input.dispatchEvent(new Event('input', { bubbles: true }));

        if (input.form) {
            input.form.requestSubmit();
        } else {
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', code: 'Enter', bubbles: true }));
        }
    },

    destroy() {
        this.stop();
    },
});
