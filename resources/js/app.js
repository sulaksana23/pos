import './echo';
import Alpine from 'alpinejs';
import number from './number-input';
import customerDisplay from './pages/customer-display';
import dashboard from './pages/dashboard';
import kasir from './pages/kasir';
import productPhoto from './pages/product-photo';
import purchaseForm from './pages/purchase-form';
import purchaseGoods from './pages/purchase-goods';
import selfOrder from './pages/self-order';

window.Alpine = Alpine;

Alpine.directive('number', number).before('model');

Alpine.data('customerDisplay', customerDisplay);
Alpine.data('dashboard', dashboard);
Alpine.data('kasir', kasir);
Alpine.data('productPhoto', productPhoto);
Alpine.data('purchaseForm', purchaseForm);
Alpine.data('purchaseGoods', purchaseGoods);
Alpine.data('selfOrder', selfOrder);

Alpine.start();

function createProgressBar() {
    const bar = document.createElement('div');
    bar.className =
        'pointer-events-none fixed inset-x-0 top-0 z-[100] h-0.5 origin-left scale-x-0 ' +
        'bg-gradient-to-r from-cyan-500 to-teal-400 opacity-0 transition-all duration-300 ease-out';
    document.body.appendChild(bar);
    return bar;
}

function startProgressBar(bar) {
    clearTimeout(startProgressBar.timer);

    bar.style.transitionDuration = '200ms';
    bar.style.transform = 'scaleX(0.3)';
    bar.classList.remove('opacity-0', 'scale-x-0');

    startProgressBar.timer = setTimeout(() => {
        bar.style.transitionDuration = '4000ms';
        bar.style.transform = 'scaleX(0.8)';
    }, 250);
}

function finishProgressBar(bar) {
    clearTimeout(startProgressBar.timer);

    bar.style.transitionDuration = '200ms';
    bar.style.transform = 'scaleX(1)';

    setTimeout(() => {
        bar.classList.add('opacity-0', 'scale-x-0');
        bar.style.transitionDuration = '0ms';
        bar.style.transform = 'scaleX(0)';
    }, 250);
}

function createPageLoader() {
    const loader = document.createElement('div');
    loader.className =
        'pointer-events-none fixed inset-0 z-[90] flex items-center justify-center bg-slate-900/10 ' +
        'opacity-0 backdrop-blur-[1px] transition-opacity duration-200';
    loader.hidden = true;
    loader.setAttribute('aria-hidden', 'true');
    loader.innerHTML =
        '<div class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 ' +
        'shadow-lg shadow-slate-900/5">' +
        '<span class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-slate-200 border-t-cyan-600" ' +
        'role="status" aria-label="Memuat"></span>' +
        '<span class="text-xs font-medium text-slate-600">Memuat halaman...</span>' +
        '</div>';
    document.body.appendChild(loader);

    return loader;
}

let pageLoaderTimer;

function startPageLoader() {
    clearTimeout(pageLoaderTimer);

    pageLoaderTimer = setTimeout(() => {
        window.__pageLoader.hidden = false;
        window.__pageLoader.setAttribute('aria-hidden', 'false');
        document.body.setAttribute('aria-busy', 'true');

        requestAnimationFrame(() => {
            window.__pageLoader.classList.remove('opacity-0');
            window.__pageLoader.classList.add('opacity-100');
        });
    }, 180);
}

function finishPageLoader() {
    clearTimeout(pageLoaderTimer);

    if (!window.__pageLoader) return;

    window.__pageLoader.hidden = true;
    window.__pageLoader.classList.add('opacity-0');
    window.__pageLoader.classList.remove('opacity-100');
    window.__pageLoader.setAttribute('aria-hidden', 'true');
    document.body.removeAttribute('aria-busy');
}

const SPINNER_HTML =
    '<span class="pointer-events-none inline-block h-3.5 w-3.5 animate-spin rounded-full ' +
    'border-2 border-white/30 border-t-white align-middle" role="status" aria-label="Memuat"></span>' +
    '<span class="sr-only">Memproses...</span>';

function handleFormSubmit(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.target === '_blank' || form.dataset.loading === 'off') return;

    const button = form.querySelector('button[type="submit"]');

    if (!button || button.disabled) return;

    if (button.dataset.originalHtml === undefined) {
        button.dataset.originalHtml = button.innerHTML;
        button.disabled = true;
        button.classList.add('cursor-wait', 'opacity-80');
        button.insertAdjacentHTML('afterbegin', SPINNER_HTML);
    }

    startPageLoader();
}

function handleLinkClick(event) {
    if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey ||
        !(event.target instanceof Element)
    ) {
        return;
    }

    const link = event.target.closest('a[href]');
    if (
        !link ||
        link.target === '_blank' ||
        link.hasAttribute('download') ||
        link.getAttribute('href').startsWith('#') ||
        link.getAttribute('aria-disabled') === 'true'
    ) {
        return;
    }

    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || url.href === window.location.href) return;

    startProgressBar(window.__progressBar);
    startPageLoader();
}

document.addEventListener('DOMContentLoaded', () => {
    window.__progressBar = createProgressBar();
    window.__pageLoader = createPageLoader();

    document.addEventListener('submit', handleFormSubmit);
    document.addEventListener('click', handleLinkClick);
});

// Pulihkan state saat halaman kembali dari cache browser (tombol back).
window.addEventListener('pageshow', (event) => {
    if (event.persisted && window.__progressBar) finishProgressBar(window.__progressBar);
    finishPageLoader();

    // Kembalikan tombol submit yang sempat ter-disable.
    document.querySelectorAll('button[data-original-html]').forEach((button) => {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
        button.disabled = false;
        button.classList.remove('cursor-wait', 'opacity-80');
    });
});
