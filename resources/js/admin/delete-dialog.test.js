import test from 'node:test';
import assert from 'node:assert/strict';
import { initDeleteDialog } from './delete-dialog.js';

const element = (extra = {}) => ({
    listeners: {},
    addEventListener(type, fn) { this.listeners[type] = fn; },
    focus() { this.focused = (this.focused ?? 0) + 1; },
    ...extra,
});

function setup({ needsCode = true } = {}) {
    const parts = {
        title: element(), message: element(), codeRow: element(), code: element({ value: '' }),
        cancel: element(), confirm: element({ classList: { toggle() {} } }),
    };
    const dialog = element({
        open: false,
        querySelector: (selector) => parts[selector.match(/data-delete-(\w+)/)[1].replace('row', 'codeRow')],
        showModal() { this.open = true; },
        close() { this.open = false; this.listeners.close(); },
    });
    const doc = element({ getElementById: () => dialog });
    const hidden = { value: '' };
    const form = element({
        dataset: { message: 'Supprimer cet article ?' },
        elements: needsCode ? { delete_code: hidden } : {},
        matches: (selector) => selector === '[data-delete-form]',
        sent: 0,
        submit() { this.sent++; },
    });
    initDeleteDialog(doc);

    const ask = () => doc.listeners.submit({ target: form, preventDefault() {}, submitter: element() });
    const validate = () => dialog.listeners.submit({ preventDefault() {} });

    return { ...parts, dialog, doc, form, hidden, ask, validate };
}

test('ouvre la fenetre avec le message, sans envoyer le formulaire', () => {
    const t = setup();
    t.ask();
    assert.equal(t.dialog.open, true);
    assert.equal(t.message.textContent, 'Supprimer cet article ?');
    assert.equal(t.form.sent, 0);
    assert.equal(t.code.focused, 1);
});

test('sans code a saisir, le champ est masque et le focus va sur Annuler', () => {
    const t = setup({ needsCode: false });
    t.ask();
    assert.equal(t.codeRow.hidden, true);
    assert.equal(t.code.required, false);
    assert.equal(t.cancel.focused, 1);
    t.validate();
    assert.equal(t.form.sent, 1);
});

test('confirmer copie le code puis envoie une seule fois', () => {
    const t = setup();
    t.ask();
    t.code.value = 'secret-123';
    t.validate();
    t.validate();
    assert.equal(t.hidden.value, 'secret-123');
    assert.equal(t.form.sent, 1);
});

test('un code vide n envoie rien', () => {
    const t = setup();
    t.ask();
    t.validate();
    assert.equal(t.form.sent, 0);
});

test('annuler ferme, efface le code et n envoie rien', () => {
    const t = setup();
    t.ask();
    t.code.value = 'secret-123';
    t.cancel.listeners.click();
    assert.equal(t.dialog.open, false);
    assert.equal(t.code.value, '');
    assert.equal(t.form.sent, 0);
});

test('les autres formulaires ne sont pas interceptes', () => {
    const t = setup();
    t.doc.listeners.submit({ target: { matches: () => false }, preventDefault: () => assert.fail() });
    assert.equal(t.dialog.open, false);
});

function guarded(email) {
    const t = setup();
    const guard = { dataset: { title: 'Confirmer', message: 'Changer ?', actionLabel: 'Enregistrer', watch: 'email', initial: 'a@b.test' } };
    let prevented = false;
    const form = {
        dataset: {},
        elements: { delete_code: { value: '' }, email: { value: email } },
        matches: () => false,
        querySelector: () => guard,
    };
    t.doc.listeners.submit({ target: form, preventDefault: () => { prevented = true; } });

    return { ...t, prevented };
}

test('un formulaire protege ouvre la fenetre avec ses propres libelles', () => {
    const t = guarded('nouveau@b.test');
    assert.equal(t.prevented, true);
    assert.equal(t.title.textContent, 'Confirmer');
    assert.equal(t.confirm.textContent, 'Enregistrer');
});

test('un champ surveille inchange laisse partir le formulaire', () => {
    const t = guarded(' A@B.test ');
    assert.equal(t.prevented, false);
    assert.equal(t.dialog.open, false);
});

function onlyWhenFilled(value) {
    const t = setup();
    const form = {
        dataset: {},
        elements: { delete_code: { value: '' }, new_delete_code: { value } },
        matches: () => false,
        querySelector: () => ({ dataset: { message: 'Changer ?', when: 'new_delete_code' } }),
    };
    t.doc.listeners.submit({ target: form, preventDefault() {} });

    return t.dialog.open;
}

test('data-when : la fenetre ne s ouvre que si le champ est rempli', () => {
    assert.equal(onlyWhenFilled(''), false);
    assert.equal(onlyWhenFilled('nouveau-code'), true);
});

test('telechargement : envoie le code puis ferme la fenetre sans le garder', () => {
    const t = setup();
    const hidden = { value: '' };
    let posted;
    const form = {
        dataset: {},
        elements: { delete_code: hidden },
        matches: () => false,
        querySelector: () => ({ dataset: { message: 'Telecharger ?', download: '1' } }),
        submit: () => { posted = hidden.value; },
    };
    t.doc.listeners.submit({ target: form, preventDefault() {} });
    t.code.value = 'secret-123';
    t.validate();

    assert.equal(posted, 'secret-123');
    assert.equal(t.dialog.open, false);
    assert.equal(hidden.value, '');
});
