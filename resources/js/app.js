import {localize} from './locale';
import './bootstrap';
import './operational-dates';
import './geography';
import './stock-receipts';
import './eligibility-rules';
import './back-navigation';
import './distribution-schedule';

// ---- theme: light / dark / auto, remembered in this browser ----
function applyTheme(mode) {
    const dark = mode === 'dark' || (mode === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
    document.querySelectorAll('[data-theme-toggle]').forEach(button => button.setAttribute('aria-pressed', String(dark)));
}
document.querySelectorAll('[data-theme-toggle]').forEach(button => {
    button.setAttribute('aria-pressed', String(document.documentElement.classList.contains('dark')));
});
document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-theme-toggle]');
    if (!t) return;
    const next = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
    try { localStorage.setItem('ohon-theme', next); } catch (err) {}
    applyTheme(next);
});

// ---- sidebar drawer on phones ----
const sidebar = document.getElementById('sidebar');
const sidebarOpen = document.getElementById('sidebar-open');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const workspace = document.querySelector('.workspace-body');
const root = document.documentElement;
const desktop = matchMedia('(min-width: 1024px)');
function setSidebar(open) {
    if (!sidebar || !sidebarOpen) return;
    root.toggleAttribute('data-sidebar-open', open);
    sidebarOpen.setAttribute('aria-expanded', String(open));
    if (workspace) workspace.inert = open;
    if (open) sidebar.querySelector('.sidebar-dismiss')?.focus();
    else if (!desktop.matches) sidebarOpen.focus();
}
sidebarOpen?.addEventListener('click', () => setSidebar(true));
document.querySelectorAll('[data-sidebar-close]').forEach((el) => el.addEventListener('click', () => setSidebar(false)));
sidebarToggle?.setAttribute('aria-pressed', String(root.dataset.sidebar === 'compact'));
sidebarToggle?.addEventListener('click', () => {
    const compact = root.dataset.sidebar !== 'compact';
    root.dataset.sidebar = compact ? 'compact' : 'expanded';
    sidebarToggle.setAttribute('aria-pressed', String(compact));
    try { localStorage.setItem('ohon-sidebar', root.dataset.sidebar); } catch {}
});
desktop.addEventListener('change', () => { if (desktop.matches && root.hasAttribute('data-sidebar-open')) setSidebar(false); });
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && root.hasAttribute('data-sidebar-open')) setSidebar(false);
    if (event.key === 'Escape' && event.target instanceof Element) {
        const menu = event.target.closest('details[data-dropdown][open]');
        if (menu) { menu.open = false; menu.querySelector('summary')?.focus(); }
    }
});

// ---- dialogs ----
document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-open-modal]');
    if (open) { document.getElementById(open.dataset.openModal)?.showModal(); return; }
    if (e.target.closest('[data-close-modal]')) { e.target.closest('dialog')?.close(); return; }
    if (e.target.tagName === 'DIALOG') e.target.close(); // click on the backdrop
});

// ---- confirm dialog for forms that carry data-confirm ----
const confirmDialog = document.getElementById('confirm-dialog');
document.addEventListener('submit', (e) => {
    const f = e.target;
    if (!f.dataset || f.dataset.confirm === undefined || f.dataset.confirmed === '1' || !confirmDialog || !confirmDialog.showModal) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    document.getElementById('confirm-text').textContent = f.dataset.confirm || localize('هل أنت متأكد؟');
    confirmDialog.returnValue = '';
    const submitter = e.submitter;
    confirmDialog.addEventListener('close', function once() {
        confirmDialog.removeEventListener('close', once);
        if (confirmDialog.returnValue === 'ok') {
            f.dataset.confirmed = '1';
            f.requestSubmit(submitter ?? undefined);
            delete f.dataset.confirmed;
        }
    });
    confirmDialog.showModal();
}, true);

// ---- toasts: flash messages move to the corner and fade out (errors stay longer) ----
const area = document.getElementById('toasts');
document.querySelectorAll('[data-toast]').forEach((t) => {
    if (!area) return;
    area.appendChild(t);
    setTimeout(() => t.remove(), t.dataset.type === 'error' ? 9000 : 4500);
});

// ---- double submit protection and progress text ----
document.addEventListener('submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented || f.dataset.noLoading !== undefined || f.method.toLowerCase() !== 'post') return;
    if (f.dataset.submitting === '1') { e.preventDefault(); return; }
    f.dataset.submitting = '1';
    setTimeout(() => {
        f.querySelectorAll('button:not([type=button]):not(:disabled)').forEach((btn) => {
            btn.disabled = true;
            btn.dataset.label = btn.textContent;
            btn.dataset.busyButton = '1';
            if (!btn.name) btn.textContent = localize('جارٍ التنفيذ…');
        });
    }, 0);
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting]').forEach(form => delete form.dataset.submitting);
    document.querySelectorAll('[data-busy-button]').forEach(button => {
        button.disabled = false;
        button.textContent = button.dataset.label;
        delete button.dataset.busyButton;
    });
});
// close an open dropdown when clicking elsewhere
document.addEventListener('click', (e) => {
    document.querySelectorAll('details[data-dropdown][open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
import './household-registration';

const review = document.querySelector('[data-import-review]');
if (review) {
    const key = 'ohon-import:' + review.dataset.importReview;
    const boxes = [...review.elements].filter(element => element.matches('input[type=checkbox][name="update[]"]'));
    const counter = document.querySelector('[data-selected-count]');
    let ids = new Set();
    try { ids = new Set(JSON.parse(sessionStorage.getItem(key) ?? '[]')); } catch {}
    const count = () => { if (counter) counter.textContent = localize('صفوف محددة للتحديث: ') + ids.size; };
    for (const box of boxes) {
        box.checked = ids.has(box.value);
        box.addEventListener('change', () => {
            if (box.checked) ids.add(box.value);
            else ids.delete(box.value);
            try { sessionStorage.setItem(key, JSON.stringify([...ids])); } catch {}
            count();
        });
    }
    review.addEventListener('submit', () => {
        const input = review.querySelector('[name=update_json]') ?? document.createElement('input');
        input.type = 'hidden';
        input.name = 'update_json';
        input.value = JSON.stringify([...ids]);
        review.append(input);
    });
    count();
}
import './registry-scanner';
import './forms';
