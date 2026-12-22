import './bootstrap';
import '../css/app.css';

/* ── Bootstrap 5 JS (dropdowns, collapse, modals, tooltips) ─────────────── */
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

/* ── OverlayScrollbars (AdminLTE sidebar) ───────────────────────────────── */
import { OverlayScrollbars } from 'overlayscrollbars';
window.OverlayScrollbars = OverlayScrollbars;

/* ── AdminLTE 4 (sidebar toggle, treeview, push-menu) ───────────────────── */
import 'admin-lte';

/* ── HTMX ───────────────────────────────────────────────────────────────── */
import htmx from 'htmx.org';
window.htmx = htmx;

/* ── Alpine (small toggles) ─────────────────────────────────────────────── */
import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.start();

/* ──────────────────────────────────────────────────────────────────────────
   HTMX ⇄ CodeIgniter wiring
   ────────────────────────────────────────────────────────────────────────── */

// Send the data of DELETE requests in the body, not in the URL (URLs end up in
// server logs, and the forms contain the CSRF token).
htmx.config.methodsThatUseUrlParams = ['get'];

// Attach the CSRF token to every htmx request, and mark it as AJAX: CodeIgniter
// then does not remember it as the page to go "back" to.
document.addEventListener('htmx:configRequest', (event) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (token) {
        event.detail.headers['X-CSRF-TOKEN'] = token;
    }
    event.detail.headers['X-Requested-With'] = 'XMLHttpRequest';
});

// Global slim progress bar on any htmx request.
const progress = () => document.getElementById('htmx-progress');
document.addEventListener('htmx:beforeRequest', () => {
    const bar = progress();
    if (!bar) return;
    bar.classList.add('active');
    bar.style.width = '35%';
});
document.addEventListener('htmx:beforeSwap', () => {
    const bar = progress();
    if (bar) bar.style.width = '80%';
});
document.addEventListener('htmx:afterRequest', () => {
    const bar = progress();
    if (!bar) return;
    bar.style.width = '100%';
    setTimeout(() => {
        bar.classList.remove('active');
        bar.style.width = '0';
    }, 300);
});

// ── Feather → Bootstrap Icons shim ──────────────────────────────────────────
// Legacy views use <i data-feather="name">. Convert them to <i class="bi ...">
// so we don't depend on the old feather library. Runs on load + after swaps.
const FEATHER_TO_BI = {
    'grid': 'grid-3x3-gap', 'arrow-left': 'arrow-left', 'arrow-right': 'arrow-right',
    'plus': 'plus-lg', 'credit-card': 'credit-card', 'trash-2': 'trash', 'trash': 'trash',
    'briefcase': 'briefcase', 'eye': 'eye', 'edit-2': 'pencil', 'edit': 'pencil',
    'users': 'people', 'user': 'person', 'user-x': 'person-x', 'lock': 'lock',
    'image': 'image', 'external-link': 'box-arrow-up-right', 'check': 'check-lg',
    'check-circle': 'check-circle', 'send': 'send', 'download': 'download',
    'upload': 'upload', 'mail': 'envelope', 'phone': 'telephone', 'map-pin': 'geo-alt',
    'file-text': 'file-earmark-text', 'file': 'file-earmark', 'trending-up': 'graph-up-arrow',
    'clock': 'clock', 'calendar': 'calendar3', 'settings': 'gear', 'log-out': 'box-arrow-right',
    'x': 'x-lg', 'alert-circle': 'exclamation-circle', 'alert-triangle': 'exclamation-triangle',
    'chevrons-up': 'chevron-up',
};

function applyFeatherShim(root = document) {
    root.querySelectorAll('[data-feather]').forEach((el) => {
        const name = el.getAttribute('data-feather');
        const bi = FEATHER_TO_BI[name] || 'square';
        el.classList.add('bi', 'bi-' + bi);
        // Map any explicit pixel width onto font-size so the glyph scales.
        const w = el.style.width;
        if (w) el.style.fontSize = w;
        el.style.width = '';
        el.style.height = '';
        el.removeAttribute('data-feather');
    });
}
document.addEventListener('DOMContentLoaded', () => applyFeatherShim());
document.addEventListener('htmx:afterSwap', (e) => applyFeatherShim(e.target));

// Re-init Bootstrap tooltips after every swap (and on load).
function initTooltips(root = document) {
    root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        if (!bootstrap.Tooltip.getInstance(el)) new bootstrap.Tooltip(el);
    });
}
document.addEventListener('DOMContentLoaded', () => initTooltips());
document.addEventListener('htmx:afterSwap', (e) => initTooltips(e.target));

// Show a dismissible message at the top of the page. The message is inserted as
// text, never as HTML: it can contain what users typed.
function flash(level, message) {
    const holder = document.getElementById('flash-holder');
    if (!holder || !message) return;
    const el = document.createElement('div');
    el.className = `alert alert-${level} alert-dismissible fade show shadow-sm`;
    el.setAttribute('role', 'alert');
    el.textContent = message;
    el.insertAdjacentHTML('beforeend', '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
    holder.appendChild(el);
    // Mistakes stay until they are closed.
    if (level === 'success') setTimeout(() => bootstrap.Alert.getOrCreateInstance(el).close(), 4000);
}

// Requested by the server via HX-Trigger.
document.addEventListener('flash', (event) => {
    const { level = 'success', message = '' } = event.detail || {};
    flash(level, message);
});

// Without this, a request that fails would seem to do nothing.
document.addEventListener('htmx:responseError', (event) => {
    const { status } = event.detail.xhr;
    flash('danger', status === 403
        ? 'That was not allowed. If this page has been open for a long time, reload it and try again.'
        : `Something went wrong (error ${status}). Please reload the page and try again.`);
});
document.addEventListener('htmx:sendError', () => flash('danger', 'Could not reach the server. Check your connection and try again.'));

// ── Shared HTMX modal ───────────────────────────────────────────────────────
// Any element with hx-target="#app-modal-content" loads a form into the shared
// modal; we open it once the content arrives, and close it on request.
function appModal() {
    const el = document.getElementById('app-modal');
    return el ? bootstrap.Modal.getOrCreateInstance(el) : null;
}
document.addEventListener('htmx:afterSwap', (e) => {
    if (e.target.id === 'app-modal-content') {
        appModal()?.show();
    }
});
// Server can request the modal be closed via HX-Trigger: closeModal
document.body.addEventListener('closeModal', () => appModal()?.hide());
// Clear stale content after the modal is dismissed so the next open is fresh.
document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('app-modal');
    el?.addEventListener('hidden.bs.modal', () => {
        const c = document.getElementById('app-modal-content');
        if (c) c.innerHTML = '';
    });
});

// Wire OverlayScrollbars onto the sidebar once the DOM is ready.
document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.querySelector('.app-sidebar .sidebar-wrapper')
        || document.querySelector('.app-sidebar');
    if (sidebar && window.OverlayScrollbars) {
        OverlayScrollbars(sidebar, {
            scrollbars: { theme: 'os-theme-light', autoHide: 'leave', clickScroll: true },
        });
    }
});
