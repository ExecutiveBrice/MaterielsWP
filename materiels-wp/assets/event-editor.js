(() => {
    'use strict';

    const section = document.getElementById('materiels-wp-settings-events');
    const dialog = section?.querySelector('[data-mwp-event-editor]');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    const fields = dialog.querySelector('form').elements;
    const borrower = fields.namedItem('borrower_id');
    let opener;
    let formerBorrower;

    section.querySelectorAll('[data-mwp-edit-event]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
            const event = JSON.parse(button.dataset.mwpEditEvent);
            fields.namedItem('event_id').value = event.id;
            fields.namedItem('_wpnonce').value = event.nonce;
            fields.namedItem('name').value = event.name;
            for (const boundary of ['start', 'end']) {
                const [day, time] = event[boundary + '_local'].split('T');
                fields.namedItem(boundary + '_day').value = day;
                fields.namedItem(boundary + '_time').value = time;
            }

            formerBorrower?.remove();
            borrower.value = event.borrower_id;
            if (borrower.selectedIndex === -1) {
                formerBorrower = new Option(event.borrower_name, event.borrower_id, false, true);
                borrower.add(formerBorrower);
            }

            opener = button;
            dialog.showModal();
            document.documentElement.classList.add('mwp-modal-open');
            fields.namedItem('name').focus();
        });
    });

    dialog.querySelector('[data-mwp-event-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        document.documentElement.classList.remove('mwp-modal-open');
        opener?.focus();
    });
})();
