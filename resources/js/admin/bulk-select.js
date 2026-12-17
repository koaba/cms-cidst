/**
 * Selection multiple d'une liste (suppression en groupe). Les cases [data-bulk-item] sont rattachees au formulaire
 * [data-bulk-form] par leur attribut form ; ce module active le bouton [data-bulk-submit], tient la case
 * [data-bulk-all] (limitee a la page affichee) et met le nombre d'elements dans le message de la fenetre de confirmation.
 */
export function initBulkSelect(doc) {
    const form = doc.querySelector('[data-bulk-form]');
    if (!form) return;

    const all = doc.querySelector('[data-bulk-all]');
    const submit = doc.querySelector('[data-bulk-submit]');
    const items = () => [...doc.querySelectorAll('[data-bulk-item]')];

    const refresh = () => {
        const boxes = items();
        const count = boxes.filter((box) => box.checked).length;

        submit.disabled = count === 0;
        form.dataset.message = count === 1
            ? form.dataset.messageOne
            : form.dataset.messageMany.replace(':count', count);
        all.checked = count > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    };

    doc.addEventListener('change', (event) => {
        if (event.target.matches('[data-bulk-all]')) {
            items().forEach((box) => { box.checked = event.target.checked; });
        } else if (!event.target.matches('[data-bulk-item]')) {
            return;
        }
        refresh();
    });

    refresh();
}
