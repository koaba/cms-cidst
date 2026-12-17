/**
 * Fenetre unique de suppression. <dialog> + showModal() fournit nativement Echap, le fond
 * inerte et le retour du focus ; ce module ne gere que le message, le code et l'envoi.
 */
export function initDeleteDialog(doc) {
    const dialog = doc.getElementById('delete-dialog');
    if (!dialog) return;

    const part = (name) => dialog.querySelector(`[data-delete-${name}]`);
    const message = part('message');
    const codeRow = part('row');
    const code = part('code');
    const cancel = part('cancel');
    const confirm = part('confirm');
    let form = null;

    doc.addEventListener('submit', (event) => {
        if (!event.target.matches('[data-delete-form]')) return;
        event.preventDefault();

        form = event.target;
        const needsCode = Boolean(form.elements.delete_code);

        message.textContent = form.dataset.message;
        codeRow.hidden = !needsCode;
        code.required = needsCode;
        code.value = '';
        confirm.disabled = false;
        dialog.showModal();
        (needsCode ? code : cancel).focus();
    });

    dialog.addEventListener('submit', (event) => {
        event.preventDefault();
        const field = form?.elements.delete_code;
        if (!form || (field && code.value === '')) return;

        if (field) field.value = code.value;
        const target = form;
        form = null;
        confirm.disabled = true;
        // submit() ne redeclenche ni l'evenement submit ni le onsubmit="return false".
        target.submit();
    });

    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        code.value = '';
        form = null;
    });
}
