(() => {
    'use strict';

    const workspace = document.querySelector('.materiels-wp');
    if (!workspace) {
        return;
    }

    function focusDestination() {
        const id = window.location.hash.slice(1);
        const destination = document.getElementById(id);
        if (!destination || !workspace.contains(destination) || destination.tabIndex !== -1) {
            return;
        }

        const feedback = destination.querySelector('[role="status"]');
        if (feedback) {
            feedback.tabIndex = -1;
        }
        (feedback || destination).focus();
    }

    window.addEventListener('hashchange', focusDestination);
    window.addEventListener('load', () => window.requestAnimationFrame(focusDestination), { once: true });

    const dialog = workspace.querySelector('[data-mwp-event-dialog]');
    const info = workspace.querySelector('[data-mwp-event-info]');
    const catalogue = workspace.querySelector('#materiels-wp-catalogue');
    if (dialog && typeof dialog.showModal === 'function') {
        const content = dialog.querySelector('[data-mwp-event-content]');
        const infoForm = info?.querySelector('form');
        const materialTrigger = workspace.querySelector('[data-mwp-event-open="materials"]');
        const finish = dialog.querySelector('[data-mwp-event-finish]');
        let restoreContent = null;
        let opener = null;

        function openEvent(step, trigger) {
            const panel = step === 'info' ? infoForm : (materialTrigger && catalogue);
            if (!panel || dialog.open) {
                return;
            }
            opener = trigger;
            const placeholder = document.createComment('event-panel');
            panel.before(placeholder);
            content.append(panel);
            const filterForm = step === 'materials' ? panel.querySelector('form[method="get"]') : null;
            const clearLink = filterForm?.querySelector('a');
            const filterAction = filterForm?.getAttribute('action');
            const clearHref = clearLink?.getAttribute('href');
            if (filterForm) {
                filterForm.setAttribute('action', '#materiels-wp-event-materials');
            }
            if (clearLink) {
                const url = new URL(clearLink.href);
                url.hash = 'materiels-wp-event-materials';
                clearLink.href = url.href;
            }
            restoreContent = () => {
                placeholder.replaceWith(panel);
                if (filterForm) {
                    filterForm.setAttribute('action', filterAction);
                }
                if (clearLink) {
                    clearLink.setAttribute('href', clearHref);
                }
            };
            dialog.querySelectorAll('[data-mwp-step]').forEach((item) => {
                if (item.dataset.mwpStep === step) {
                    item.setAttribute('aria-current', 'step');
                } else {
                    item.removeAttribute('aria-current');
                }
            });
            finish.hidden = step !== 'materials';
            dialog.showModal();
            document.documentElement.classList.add('mwp-modal-open');
            (panel.querySelector('[role="status"], input:not([type="hidden"]), select') || finish).focus();
        }

        if (infoForm) {
            info.hidden = true;
        }
        workspace.querySelectorAll('[data-mwp-event-open]').forEach((button) => {
            button.hidden = false;
            button.addEventListener('click', () => openEvent(button.dataset.mwpEventOpen, button));
        });
        dialog.querySelectorAll('[data-mwp-event-close]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('close', () => {
            restoreContent?.();
            restoreContent = null;
            document.documentElement.classList.remove('mwp-modal-open');
            if (window.location.hash === '#materiels-wp-event-materials') {
                const url = new URL(window.location.href);
                url.hash = 'materiels-wp-event';
                window.history.replaceState(window.history.state, '', url);
            }
            opener?.focus();
        });
        function resumeMaterials() {
            if (window.location.hash === '#materiels-wp-event-materials') {
                openEvent('materials', materialTrigger);
            }
        }
        window.addEventListener('hashchange', resumeMaterials);
        resumeMaterials();
    }

    const fiche = workspace.querySelector('[data-mwp-nonce]');
    if (!fiche) {
        return;
    }

    let pending = false;
    fiche.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.dataset.mwpRoute) {
            return;
        }

        const endpoint = new URL(form.dataset.mwpRoute, window.location.href);
        if (endpoint.origin !== window.location.origin) {
            return;
        }

        event.preventDefault();
        if (pending) {
            return;
        }
        pending = true;
        fiche.setAttribute('aria-busy', 'true');
        const submitter = event.submitter || form.querySelector('button[type="submit"]');
        submitter.setAttribute('aria-disabled', 'true');

        let error = form.querySelector('.mwp-form-error');
        if (!error) {
            error = document.createElement('p');
            error.className = 'mwp-form-error';
            error.setAttribute('role', 'alert');
            error.tabIndex = -1;
            form.append(error);
        }
        error.hidden = true;

        const fields = new FormData(form);
        const body = new URLSearchParams();
        for (const name of ['quantity', 'event_id', 'reason']) {
            if (fields.has(name)) {
                body.set(name, fields.get(name));
            }
        }

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': fiche.dataset.mwpNonce },
                body,
            });
            const result = await response.json();
            if (response.ok && Object.hasOwn(result, 'operation_id')) {
                const destination = new URL(window.location.href);
                destination.searchParams.set('materiels_wp_recorded', result.operation_id ? '1' : '0');
                destination.hash = fiche.id;
                // Fetch a fresh page even when two consecutive operations have the same URL.
                if (destination.search === window.location.search) {
                    window.history.replaceState(window.history.state, '', destination);
                    window.location.reload();
                } else {
                    window.location.replace(destination);
                }
                return;
            }
            error.textContent = typeof result.message === 'string' ? result.message : fiche.dataset.mwpError;
        } catch {
            error.textContent = fiche.dataset.mwpError;
        }

        pending = false;
        submitter.removeAttribute('aria-disabled');
        fiche.removeAttribute('aria-busy');
        error.hidden = false;
        error.focus();
    });
})();
