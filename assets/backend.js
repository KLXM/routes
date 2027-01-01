/* klxm/routes – link fields of the backend with the switch „Page | Address“ (Klxm\Routes\Backend\LinkInput) */

(() => {
    const PAGE = /^redaxo:\/\/(\d+)$/;

    function setup(box) {
        if (box.dataset.routesLinkReady) {
            return;
        }
        box.dataset.routesLinkReady = '1';
        const text = box.querySelector('[data-routes-link-pane="url"] input');
        const picked = box.querySelector('[data-routes-link-pane="page"] [data-rex-widget-value]');
        let address = PAGE.test(text.value.trim()) ? '' : text.value;   // typed address, kept while „Page“ is shown

        const show = (mode) => {
            box.dataset.routesLink = mode;
            box.querySelectorAll('[data-routes-link-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.routesLinkMode === mode)));
            box.querySelectorAll('[data-routes-link-pane]').forEach((p) => { p.hidden = p.dataset.routesLinkPane !== mode; });
        };
        box.querySelector('[data-routes-link-switch]').hidden = false;
        show(box.dataset.routesLink || 'url');

        box.addEventListener('click', (event) => {
            const button = event.target.closest('[data-routes-link-mode]');
            if (!button || button.disabled || button.dataset.routesLinkMode === box.dataset.routesLink) {
                return;
            }
            if ('page' === button.dataset.routesLinkMode) {
                // the submitted value is the picked page (or nothing yet)
                if (!PAGE.test(text.value.trim())) {
                    address = text.value;
                }
                text.value = picked.value ? 'redaxo://' + picked.value : '';
            } else if ('' === text.value || PAGE.test(text.value.trim()) && '' !== address) {
                text.value = address;
            }
            show(button.dataset.routesLinkMode);
            text.dispatchEvent(new Event('change', {bubbles: true}));
        });
        // linkmap of the core picked or removed a page
        picked.addEventListener('change', () => {
            text.value = picked.value ? 'redaxo://' + picked.value : '';
        });
    }

    const init = () => document.querySelectorAll('[data-routes-link]').forEach(setup);
    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    // content loaded later (e.g. by the core's PJAX navigation)
    document.addEventListener('rex:ready', init);
})();

/* klxm/routes – page „App und Icon“: show only the fields that apply (letters or picture, dark colors, web app) */
(() => {
    const rules = {
        text: (v) => v.mode === 'letters', fg: (v) => v.mode === 'letters', dot: (v) => v.mode === 'letters',
        dotColor: (v) => v.mode === 'letters' && v.dot, image: (v) => v.mode === 'image', svg: (v) => v.mode === 'image',
        darkBg: (v) => v.dark, darkFg: (v) => v.dark, themeDark: (v) => v.dark,
        display: (v) => v.manifest, offline: (v) => v.manifest, shortcuts: (v) => v.manifest,
    };
    const setup = (form) => {
        if (form.dataset.routesAppReady) {
            return;
        }
        form.dataset.routesAppReady = '1';
        const el = (n) => form.querySelector('[name="routes_app[' + n + ']"]:not([type=hidden])');
        const update = () => {
            const v = { mode: el('mode')?.value, dot: el('dot')?.checked, dark: el('dark')?.checked, manifest: el('manifest')?.checked };
            for (const [name, show] of Object.entries(rules)) {
                const row = form.querySelector('[name="routes_app[' + name + ']"]')?.closest('.rex-field');
                if (row) {
                    row.hidden = !show(v);
                }
            }
        };
        form.addEventListener('change', update);
        update();
    };
    const run = () => document.querySelectorAll('form[data-routes-app]').forEach(setup);
    document.addEventListener('DOMContentLoaded', run);
    document.addEventListener('rex:ready', run);
    run();
})();
