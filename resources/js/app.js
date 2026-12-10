import './bootstrap';
import Chart from 'chart.js/auto';

const dashboardPalette = () => {
    const styles = getComputedStyle(document.documentElement);
    return {
        brand: styles.getPropertyValue('--brand').trim() || '#b04a6b',
        strong: styles.getPropertyValue('--brand-strong').trim() || '#7a3049',
        beige: styles.getPropertyValue('--beige').trim() || '#e7d3be',
        text: styles.getPropertyValue('--text').trim() || '#3b2930',
        muted: styles.getPropertyValue('--muted').trim() || '#7b6a70',
        border: styles.getPropertyValue('--border').trim() || '#eadde1',
        surface: styles.getPropertyValue('--surface').trim() || '#fff',
        success: styles.getPropertyValue('--success').trim() || '#458b68',
    };
};

const dashboardCharts = [];
const initDashboardCharts = () => {
    const colors = dashboardPalette();
    document.querySelectorAll('[data-dashboard-chart]').forEach((canvas) => {
        const source = document.querySelector(`[data-chart-source="${CSS.escape(canvas.id)}"]`);
        if (!source || canvas.dataset.ready) return;
        const payload = JSON.parse(source.textContent);
        const type = canvas.dataset.dashboardChart;
        const palette = [colors.brand, colors.beige, colors.success, '#d78b72', colors.strong, '#9d7bb5'];
        const datasets = payload.datasets.map((set, index) => ({
            ...set,
            borderColor: type === 'doughnut' ? palette : palette[index],
            backgroundColor: type === 'doughnut' ? palette : `${palette[index]}24`,
            borderWidth: type === 'line' ? 2.5 : type === 'doughnut' ? 0 : 1,
            fill: type === 'line', tension: .38, pointRadius: 2, pointHoverRadius: 5,
            yAxisID: set.axis === 'right' ? 'y1' : 'y',
        }));
        const chart = new Chart(canvas, {
            type, data: { labels: payload.labels, datasets },
            options: {
                responsive: true, maintainAspectRatio: false, animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 750 },
                interaction: { intersect: false, mode: 'index' },
                plugins: { legend: { display: type === 'doughnut' || datasets.length > 1, position: 'bottom', labels: { color: colors.muted, usePointStyle: true, boxWidth: 8, padding: 18, font: { family: 'inherit' } } }, tooltip: { rtl: document.documentElement.dir === 'rtl', backgroundColor: colors.text, padding: 11, cornerRadius: 10, callbacks: { label: (context) => `${context.dataset.label ? `${context.dataset.label}: ` : ''}${Number(context.raw).toLocaleString(document.documentElement.lang)}${context.dataset.kind === 'currency' ? ` ${document.documentElement.lang === 'ar' ? 'ر.س' : 'SAR'}` : ''}` } } },
                scales: type === 'doughnut' ? {} : { x: { grid: { display: false }, ticks: { color: colors.muted, maxRotation: 0, autoSkip: true } }, y: { beginAtZero: true, grid: { color: colors.border }, ticks: { color: colors.muted } }, ...(datasets.some((set) => set.yAxisID === 'y1') ? { y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { color: colors.muted } } } : {}) },
                cutout: type === 'doughnut' ? '68%' : undefined,
            },
        });
        canvas.dataset.ready = 'true'; dashboardCharts.push(chart);
    });
};

const initDashboardMotion = () => {
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-count-up]').forEach((element) => {
        const target = Number(element.dataset.countUp);
        if (!Number.isFinite(target) || reduced) return;
        const suffix = element.innerHTML.replace(/[\d,.]+/, '');
        const start = performance.now();
        const tick = (time) => { const progress = Math.min(1, (time - start) / 700); const value = target * (1 - Math.pow(1 - progress, 3)); element.innerHTML = `${value.toLocaleString(document.documentElement.lang, { maximumFractionDigits: target % 1 ? 2 : 0 })}${suffix}`; if (progress < 1) requestAnimationFrame(tick); };
        requestAnimationFrame(tick);
    });
    document.querySelectorAll('[data-dashboard-reveal]').forEach((element, index) => { element.style.setProperty('--reveal-delay', `${Math.min(index, 8) * 45}ms`); requestAnimationFrame(() => element.classList.add('is-visible')); });
};

const applyTheme = (theme) => {
    const dark = theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.dataset.theme = theme;
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', String(dark));
    });
};

document.addEventListener('click', (event) => {
    const close = event.target.closest('[data-alert-close]');
    if (close) {
        const alert = close.closest('[data-alert]');
        alert?.classList.add('alert-leaving');
        window.setTimeout(() => alert?.remove(), 180);
        return;
    }

    const button = event.target.closest('[data-theme-toggle]');
    if (!button) return;
    const theme = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
    localStorage.theme = theme;
    applyTheme(theme);
});

const dismissToast = (toast) => {
    if (!toast || toast.dataset.dismissing === 'true') return;
    toast.dataset.dismissing = 'true';
    toast.classList.add('alert-leaving');
    window.setTimeout(() => toast.remove(), 220);
};

const scheduleToast = (toast) => {
    const duration = Number(toast?.dataset.toastDuration || 5000);
    if (!toast || !Number.isFinite(duration)) return;
    window.setTimeout(() => dismissToast(toast), duration);
};

const showToast = (message, type = 'success') => {
    const region = document.querySelector('[data-toast-region]');
    if (!region || !message) return;
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} toast-entering`;
    toast.dataset.alert = '';
    toast.dataset.toast = '';
    toast.dataset.toastDuration = '5000';
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const icon = document.createElement('span');
    icon.className = 'alert-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = type === 'success' ? '✓' : '!';
    const content = document.createElement('div');
    content.className = 'min-w-0 flex-1';
    const title = document.createElement('p');
    title.className = 'alert-title';
    title.textContent = type === 'success' ? region.dataset.successTitle : region.dataset.errorTitle;
    const body = document.createElement('div');
    body.className = 'alert-content';
    body.textContent = message;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'alert-close';
    close.dataset.alertClose = '';
    close.setAttribute('aria-label', '×');
    close.textContent = '×';
    content.append(title, body);
    toast.append(icon, content, close);
    region.append(toast);
    requestAnimationFrame(() => toast.classList.remove('toast-entering'));
    scheduleToast(toast);
};

const responseMessage = (error) => {
    const errors = error.response?.data?.errors;
    if (errors) return Object.values(errors).flat().filter(Boolean)[0];
    return error.response?.data?.message || document.querySelector('[data-toast-region]')?.dataset.errorTitle;
};

const updateCartCount = (count) => {
    document.querySelectorAll('[data-cart-count]').forEach((badge) => {
        badge.textContent = count;
        badge.hidden = Number(count) < 1;
        badge.classList.remove('count-pop');
        requestAnimationFrame(() => badge.classList.add('count-pop'));
    });
};

document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-async-cart], [data-async-wishlist]');
    if (!form || form.dataset.pending === 'true') return;
    event.preventDefault();
    form.dataset.pending = 'true';
    const button = form.querySelector('button[type="submit"], button:not([type])');
    button?.setAttribute('disabled', 'disabled');
    button?.classList.add('is-loading');

    try {
        const { data } = await window.axios.post(form.action, new FormData(form), { headers: { Accept: 'application/json' } });
        if (form.matches('[data-async-cart]')) updateCartCount(data.cart_count);
        if (form.matches('[data-async-wishlist]')) {
            const control = form.querySelector('button');
            control?.classList.toggle('is-active', Boolean(data.active));
            control?.setAttribute('aria-pressed', String(Boolean(data.active)));
            control?.setAttribute('aria-label', data.label);
            control?.setAttribute('title', data.label);
            const label = form.querySelector('[data-wishlist-label], .sr-only');
            if (label) label.textContent = data.label;
        }
        showToast(data.message, 'success');
    } catch (error) {
        showToast(responseMessage(error), 'error');
    } finally {
        form.dataset.pending = 'false';
        button?.removeAttribute('disabled');
        button?.classList.remove('is-loading');
    }
});

const submitDataFilters = (form) => {
    if (!form || form.dataset.submitting === 'true') return;
    form.dataset.submitting = 'true';
    form.classList.add('is-filtering');
    form.requestSubmit();
};

document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-debounced-search]');
    if (!input) return;
    window.clearTimeout(input._filterTimer);
    input._filterTimer = window.setTimeout(() => submitDataFilters(input.form), 450);
});

document.addEventListener('change', (event) => {
    const field = event.target.closest('[data-auto-filter-form] select, [data-auto-filter-form] input:not([data-debounced-search])');
    if (field) submitDataFilters(field.form);
});

document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-store-business-type]');
    if (!select) return;
    const requestField = select.form?.querySelector('[data-store-business-request]');
    if (requestField) requestField.hidden = select.value !== '';
});

const applyCollectionView = (tools, mode) => {
    const root = tools.closest('section, main') || document;
    const collection = root.querySelector('[data-view-collection]');
    if (!collection) return;

    collection.dataset.viewMode = mode;
    tools.querySelectorAll('[data-view-option]').forEach((button) => {
        const active = button.dataset.viewOption === mode;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
    });

    collection.querySelectorAll('table').forEach((table) => {
        const labels = [...table.querySelectorAll('thead th')].map((header) => header.textContent.trim());
        table.querySelectorAll('tbody tr').forEach((row) => row.querySelectorAll('td').forEach((cell, index) => {
            if (labels[index]) cell.dataset.label = labels[index];
        }));
    });
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-view-option]');
    if (!button) return;
    const tools = button.closest('[data-data-tools]');
    localStorage.setItem(`dataView:${tools.dataset.viewKey}`, button.dataset.viewOption);
    applyCollectionView(tools, button.dataset.viewOption);
});

document.addEventListener('click', (event) => {
    const dialog = document.querySelector('[data-logout-dialog]');

    if (event.target.closest('[data-logout-open]')) {
        dialog?.showModal();
        return;
    }

    if (event.target.closest('[data-logout-cancel]')) {
        dialog?.close();
        return;
    }

    if (event.target.closest('[data-logout-confirm]')) {
        const form = document.querySelector('[data-logout-form]');
        const confirmButton = dialog?.querySelector('[data-logout-confirm]');
        confirmButton?.classList.add('is-loading');
        confirmButton?.setAttribute('disabled', 'disabled');
        form?.submit();
    }
});

document.addEventListener('click', (event) => {
    const dialog = event.target.closest('[data-logout-dialog]');
    if (dialog && event.target === dialog) dialog.close();
});

document.addEventListener('DOMContentLoaded', () => {
    applyTheme(localStorage.theme || document.documentElement.dataset.theme || 'system');
    initDashboardCharts();
    initDashboardMotion();
    document.querySelectorAll('[data-store-business-type]').forEach((select) => {
        const requestField = select.form?.querySelector('[data-store-business-request]');
        if (requestField) requestField.hidden = select.value !== '';
    });
    document.querySelectorAll('[data-toast]').forEach(scheduleToast);

    if (document.body.classList.contains('dashboard-area')) {
        const savedSidebar = localStorage.dashboardSidebar;
        const collapsed = savedSidebar ? savedSidebar === 'collapsed' : matchMedia('(max-width: 1023px)').matches;
        document.body.classList.toggle('dashboard-sidebar-collapsed', collapsed);
        const toggle = document.querySelector('[data-dashboard-toggle]');
        toggle?.setAttribute('aria-expanded', String(!collapsed));
        toggle?.setAttribute('aria-label', collapsed ? toggle.dataset.openLabel : toggle.dataset.closeLabel);
    }

    const observer = 'IntersectionObserver' in window
        ? new IntersectionObserver((entries) => entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-revealed');
                observer.unobserve(entry.target);
            }
        }), { threshold: 0.08 })
        : null;
    document.querySelectorAll('[data-reveal]').forEach((element) => observer ? observer.observe(element) : element.classList.add('is-revealed'));

    document.querySelectorAll('form').forEach((form) => form.addEventListener('submit', () => {
        const button = form.querySelector('button[type="submit"], button:not([type])');
        if (button && !button.disabled) button.classList.add('is-loading');
    }));

    document.querySelectorAll('[data-data-tools]').forEach((tools) => {
        const saved = localStorage.getItem(`dataView:${tools.dataset.viewKey}`);
        applyCollectionView(tools, saved === 'grid' ? 'grid' : 'list');
    });
});

new MutationObserver(() => {
    const colors = dashboardPalette();
    dashboardCharts.forEach((chart) => {
        chart.options.plugins.legend.labels.color = colors.muted;
        if (chart.options.scales?.x) chart.options.scales.x.ticks.color = colors.muted;
        if (chart.options.scales?.y) { chart.options.scales.y.ticks.color = colors.muted; chart.options.scales.y.grid.color = colors.border; }
        chart.update('none');
    });
}).observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-dashboard-toggle]');
    const close = event.target.closest('[data-dashboard-close]');
    if (!toggle && !close) return;
    const collapsed = close ? true : document.body.classList.toggle('dashboard-sidebar-collapsed');
    if (close) document.body.classList.add('dashboard-sidebar-collapsed');
    localStorage.dashboardSidebar = collapsed ? 'collapsed' : 'expanded';
    const toggleButton = document.querySelector('[data-dashboard-toggle]');
    toggleButton?.setAttribute('aria-expanded', String(!collapsed));
    toggleButton?.setAttribute('aria-label', collapsed ? toggleButton.dataset.openLabel : toggleButton.dataset.closeLabel);
});

document.addEventListener('click', (event) => {
    const summary = event.target.closest('[data-nav-group] > summary');
    if (!summary || !matchMedia('(min-width: 1024px)').matches || !document.body.classList.contains('dashboard-sidebar-collapsed')) return;

    event.preventDefault();
    document.body.classList.remove('dashboard-sidebar-collapsed');
    localStorage.dashboardSidebar = 'expanded';
    const toggle = document.querySelector('[data-dashboard-toggle]');
    toggle?.setAttribute('aria-expanded', 'true');
    toggle?.setAttribute('aria-label', toggle.dataset.closeLabel);
    summary.parentElement.open = true;
});

document.addEventListener('toggle', (event) => {
    const group = event.target.closest?.('[data-nav-group]');
    if (!group?.open) return;
    group.closest('[data-dashboard-sidebar]')?.querySelectorAll('[data-nav-group][open]').forEach((other) => {
        if (other !== group && !other.classList.contains('is-active')) other.removeAttribute('open');
    });
}, true);

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-dashboard-sidebar] a') || !matchMedia('(max-width: 1023px)').matches) return;
    document.body.classList.add('dashboard-sidebar-collapsed');
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !document.body.classList.contains('dashboard-area')) return;
    document.body.classList.add('dashboard-sidebar-collapsed');
    document.querySelector('[data-dashboard-toggle]')?.setAttribute('aria-expanded', 'false');
});

const renderImagePreview = (target, sources) => {
    if (!target) return;
    target.replaceChildren(...sources.map((source) => {
        const frame = document.createElement('span');
        frame.className = 'image-preview-item';
        const image = document.createElement('img');
        image.src = source;
        image.alt = '';
        image.addEventListener('error', () => frame.classList.add('is-image-error'));
        frame.append(image);
        return frame;
    }));
};

document.addEventListener('change', (event) => {
    const input = event.target.closest('[data-image-input]');
    if (!input) return;
    renderImagePreview(document.getElementById(input.dataset.previewTarget), [...input.files].map((file) => URL.createObjectURL(file)));
    if (input.files.length && input.dataset.exclusiveInput) {
        const exclusive = document.getElementById(input.dataset.exclusiveInput);
        if (exclusive) exclusive.value = '';
    }
    if (input.name === 'primary_image' && input.files.length) {
        const url = input.closest('[data-product-media-fields]')?.querySelector('[name="primary_image_url"]');
        if (url) url.value = '';
    }
});

document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-image-url]');
    if (!input) return;
    if (input.value.trim() && input.dataset.exclusiveInput) {
        const exclusive = document.getElementById(input.dataset.exclusiveInput);
        if (exclusive) exclusive.value = '';
    }
    if (input.dataset.previewTarget) {
        renderImagePreview(document.getElementById(input.dataset.previewTarget), input.value.trim() ? [input.value.trim()] : []);
    } else {
        const row = input.closest('.image-url-row');
        let preview = row?.querySelector('.image-url-preview');
        if (!preview && row) {
            preview = document.createElement('span');
            preview.className = 'image-url-preview';
            row.prepend(preview);
        }
        if (preview) {
            preview.replaceChildren();
            if (input.value.trim()) {
                const image = document.createElement('img');
                image.src = input.value.trim();
                image.alt = '';
                image.addEventListener('error', () => preview.classList.add('is-image-error'));
                image.addEventListener('load', () => preview.classList.remove('is-image-error'));
                preview.append(image);
            }
        }
    }
    if (input.name === 'primary_image_url' && input.value.trim()) {
        const file = input.closest('[data-product-media-fields]')?.querySelector('[name="primary_image"]');
        if (file) file.value = '';
    }
});

document.addEventListener('input', (event) => {
    const form = event.target.closest('[data-category-image-form]');
    if (!form || event.target.name !== 'name_ar') return;
    const preview = form.querySelector('[data-category-preview-name]');
    if (preview) preview.textContent = event.target.value.trim() || preview.dataset.placeholder || '';
});

document.addEventListener('click', (event) => {
    const add = event.target.closest('[data-add-image-url]');
    if (add) {
        const fields = add.closest('[data-product-media-fields]');
        const template = fields?.querySelector('[data-image-url-template]');
        const list = fields?.querySelector('[data-image-url-list]');
        if (template && list && list.children.length < 12) {
            list.append(template.content.cloneNode(true));
            list.lastElementChild?.querySelector('input')?.focus();
        }
        return;
    }
    const remove = event.target.closest('[data-remove-image-url]');
    if (remove) {
        const row = remove.closest('.image-url-row');
        const list = row?.parentElement;
        if (list?.children.length === 1) row.querySelector('input').value = '';
        else row?.remove();
        return;
    }
    const thumbnail = event.target.closest('[data-product-thumbnail]');
    if (thumbnail) {
        const gallery = thumbnail.closest('[data-public-product-gallery]') || document;
        const main = gallery.querySelector('[data-product-main-image]');
        if (main) {
            main.style.opacity = '0';
            main.src = thumbnail.dataset.imageSrc;
            main.hidden = false;
            main.parentElement?.classList.remove('is-image-error');
            requestAnimationFrame(() => { main.style.opacity = '1'; });
        }
        thumbnail.parentElement?.querySelectorAll('[data-product-thumbnail]').forEach((item) => {
            const active = item === thumbnail;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-pressed', String(active));
        });
        const counter = gallery.querySelector('[data-gallery-current]');
        if (counter) counter.textContent = thumbnail.dataset.imageIndex || '1';
        return;
    }
    const expand = event.target.closest('[data-gallery-expand]');
    if (expand) {
        const image = expand.closest('[data-public-product-gallery]')?.querySelector('[data-product-main-image]');
        const lightbox = document.querySelector('[data-product-lightbox]');
        if (image && lightbox) {
            lightbox.querySelector('img').src = image.currentSrc || image.src;
            lightbox.showModal();
        }
        return;
    }
    const close = event.target.closest('[data-gallery-close]');
    if (close) {
        close.closest('dialog')?.close();
    }
});

document.addEventListener('click', (event) => {
    const lightbox = event.target.closest?.('[data-product-lightbox]');
    if (lightbox && event.target === lightbox) lightbox.close();
});

document.addEventListener('keydown', (event) => {
    const gallery = document.querySelector('[data-public-product-gallery]');
    if (!gallery || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    const thumbnails = [...gallery.querySelectorAll('[data-product-thumbnail]')];
    if (thumbnails.length < 2) return;
    const active = Math.max(0, thumbnails.findIndex((item) => item.classList.contains('is-active')));
    const forward = document.documentElement.dir === 'rtl' ? event.key === 'ArrowLeft' : event.key === 'ArrowRight';
    thumbnails[(active + (forward ? 1 : -1) + thumbnails.length) % thumbnails.length].click();
});

document.addEventListener('error', (event) => {
    const image = event.target.closest?.('[data-fallback-image]');
    if (!image) return;
    image.hidden = true;
    image.parentElement?.classList.add('is-image-error');
}, true);

const initializeHeroParallax = () => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || matchMedia('(pointer: coarse)').matches) return;

    document.querySelectorAll('[data-hero-scene]').forEach((scene) => {
        const layers = [...scene.querySelectorAll('[data-depth]')];
        let bounds;
        let frame;
        let pointerX = 0;
        let pointerY = 0;

        const paint = () => {
            layers.forEach((layer) => {
                const depth = Number(layer.dataset.depth || 1);
                layer.style.setProperty('--shift-x', `${(pointerX * depth * 1.6).toFixed(2)}px`);
                layer.style.setProperty('--shift-y', `${(pointerY * depth * 1.05).toFixed(2)}px`);
            });
            frame = null;
        };

        scene.addEventListener('pointerenter', () => { bounds = scene.getBoundingClientRect(); }, { passive: true });
        scene.addEventListener('pointermove', (event) => {
            bounds ||= scene.getBoundingClientRect();
            pointerX = ((event.clientX - bounds.left) / bounds.width - .5) * 2;
            pointerY = ((event.clientY - bounds.top) / bounds.height - .5) * 2;
            frame ||= requestAnimationFrame(paint);
        }, { passive: true });
        scene.addEventListener('pointerleave', () => {
            pointerX = 0;
            pointerY = 0;
            bounds = null;
            frame ||= requestAnimationFrame(paint);
        }, { passive: true });
    });
};

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeHeroParallax);
else initializeHeroParallax();

const setMobileNavigation = (open) => {
    document.body.classList.toggle('mobile-nav-open', open);
    document.querySelector('[data-mobile-nav-open]')?.setAttribute('aria-expanded', String(open));
    document.querySelector('[data-mobile-nav-open]')?.setAttribute('aria-label', open ? document.querySelector('[data-mobile-nav-close]')?.ariaLabel || '' : document.querySelector('[data-mobile-nav-open]')?.ariaLabel || '');
    document.querySelector('[data-mobile-nav-close]')?.closest('[aria-hidden]')?.setAttribute('aria-hidden', String(!open));
};

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-mobile-nav-open]')) {
        setMobileNavigation(true);
        requestAnimationFrame(() => document.querySelector('.mobile-nav-drawer input')?.focus());
        return;
    }
    if (event.target.closest('[data-mobile-nav-close]') || event.target.closest('.mobile-nav-drawer a')) setMobileNavigation(false);
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.body.classList.contains('mobile-nav-open')) setMobileNavigation(false);
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        const search = document.querySelector('.navbar-search input');
        if (search) {
            event.preventDefault();
            search.focus();
        }
    }
});

document.addEventListener('toggle', (event) => {
    const dropdown = event.target.closest?.('.account-dropdown');
    if (!dropdown?.open) return;
    document.querySelectorAll('.account-dropdown[open]').forEach((other) => { if (other !== dropdown) other.removeAttribute('open'); });
}, true);
