// Giving a document's PDF to a client: through the phone's own share menu
// (WhatsApp, email ...) where there is one, or else as a download. Used by the
// Send menu, documents/_send_menu.php.

const files = new Map(); // address of the PDF => promise of the file

function load(url, name) {
    if (!files.has(url)) {
        files.set(url, fetch(url, { headers: { Accept: 'application/pdf' } }).then(async (response) => {
            if (!response.ok || !response.headers.get('Content-Type')?.includes('pdf')) throw new Error(`Error ${response.status}`);
            return new File([await response.blob()], name, { type: 'application/pdf' });
        }).catch((error) => {
            files.delete(url);
            throw error;
        }));
    }
    return files.get(url);
}

const canShare = () => {
    const sample = new File([''], 'a.pdf', { type: 'application/pdf' });
    return Boolean(navigator.canShare?.({ files: [sample] }));
};

function download(file) {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(file);
    link.download = file.name;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

// The client has it now, so it is no longer a draft.
async function markSent(url) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '', 'X-Requested-With': 'XMLHttpRequest', 'HX-Request': 'true' },
    });
    if (!response.ok) throw new Error(`Error ${response.status}`);
    window.location.reload();
}

export default function sharePdf(flash) {
    if (canShare()) {
        document.querySelectorAll('[data-pdf-share]').forEach((button) => { button.hidden = false; });
    }

    // Phones only open the share menu right after a tap. So fetch the file when
    // the menu opens, to have it ready.
    document.addEventListener('show.bs.dropdown', (event) => {
        const url = event.target.closest('[data-pdf-ahead]')?.dataset.pdfAhead;
        const button = event.target.parentElement?.querySelector('[data-pdf-name]');
        if (url && button && canShare()) load(url, button.dataset.pdfName).catch(() => {});
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-pdf]');
        if (!button) return;
        event.preventDefault();
        const { pdf, pdfName, pdfTitle, pdfSent } = button.dataset;

        try {
            const file = await load(pdf, pdfName);
            if ('pdfShare' in button.dataset) {
                await navigator.share({ files: [file], title: pdfTitle, text: pdfTitle });
            } else {
                download(file);
            }
            if (pdfSent) await markSent(pdfSent);
        } catch (error) {
            if (error.name === 'AbortError') return; // they closed the share menu
            flash('danger', error.name === 'NotAllowedError'
                ? 'The PDF took a while to make. It is ready now: tap Share again.'
                : 'That did not work. Check your connection and try again.');
        }
    });

    // WhatsApp opens in another tab. This page is out of date when they return.
    document.addEventListener('submit', (event) => {
        if (!event.target.matches('[data-reload-on-return]')) return;
        const reload = () => { if (document.visibilityState === 'visible') window.location.reload(); };
        setTimeout(() => {
            if (document.visibilityState === 'hidden') document.addEventListener('visibilitychange', reload);
            else window.addEventListener('focus', reload, { once: true });
        }, 1000);
    });

    // Buttons that copy the text of a field.
    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-copy]');
        if (!button) return;
        const field = document.querySelector(button.dataset.copy);
        try {
            await navigator.clipboard.writeText(field.value);
        } catch {
            field.select(); // without https there is no clipboard for scripts
            document.execCommand('copy');
        }
        button.textContent = 'Copied';
    });
}
