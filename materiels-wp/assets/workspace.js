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

    const fiche = workspace.querySelector('[data-mwp-nonce]');
    if (!fiche) {
        return;
    }

    const loanButton = fiche.querySelector('[data-mwp-today]');
    if (loanButton) {
        const start = loanButton.form.elements.start_date;
        const due = loanButton.form.elements.due_date;
        function updateDates() {
            due.min = start.value;
            loanButton.textContent = start.value > loanButton.dataset.mwpToday
                ? loanButton.dataset.mwpReservation
                : loanButton.dataset.mwpLoan;
        }
        start.addEventListener('input', updateDates);
        updateDates();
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
        for (const name of ['quantity', 'borrower_id', 'start_date', 'due_date', 'reason']) {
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
