/**
 * Fenetre unique de confirmation par code (suppressions et formulaires proteges). <dialog> + showModal() fournit nativement Echap, le fond
 * inerte et le retour du focus ; ce module ne gere que le message, le code et l'envoi.
 */
export function initDeleteDialog(doc) {
    const dialog = doc.getElementById('delete-dialog');
    if (!dialog) return;

    const part = (name) => dialog.querySelector(`[data-delete-${name}]`);
    const title = part('title');
    const message = part('message');
    const codeRow = part('row');
    const code = part('code');
    const cancel = part('cancel');
    const confirm = part('confirm');
    let form = null;
    let isDownload = false;

    doc.addEventListener('submit', (event) => {
        const isDelete = event.target.matches('[data-delete-form]');
        const guard = isDelete ? null : event.target.querySelector?.('[data-code-guard]');
        if (!isDelete && !guard) return;

        const options = (guard ?? event.target).dataset;
        // Champ surveille inchange (ex. e-mail du profil) : rien a confirmer.
        const normalize = (value) => value.trim().toLowerCase();
        if (options.watch && normalize(event.target.elements[options.watch].value) === normalize(options.initial)) return;
        if (options.when && event.target.elements[options.when].value === '') return;
        event.preventDefault();

        form = event.target;
        isDownload = Boolean(options.download);
        const needsCode = Boolean(form.elements.delete_code);

        title.textContent = options.title ?? 'Confirmer la suppression';
        message.textContent = options.message;
        confirm.textContent = options.actionLabel ?? 'Supprimer';
        confirm.classList.toggle('btn-error', isDelete);
        confirm.classList.toggle('btn-primary', !isDelete);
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
        // Un fichier telecharge ne change pas de page : fermer ici et ne pas laisser le code dans le formulaire.
        if (isDownload) {
            if (field) field.value = '';
            dialog.close();
        }
    });

    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        code.value = '';
        form = null;
    });
}
