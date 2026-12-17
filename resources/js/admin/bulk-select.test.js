import test from 'node:test';
import assert from 'node:assert/strict';
import { initBulkSelect } from './bulk-select.js';

const checkbox = (selector, checked = false) => ({ checked, indeterminate: false, matches: (s) => s === selector });

function setup({ checked = [false, false, false] } = {}) {
    const items = checked.map((value) => checkbox('[data-bulk-item]', value));
    const all = checkbox('[data-bulk-all]');
    const submit = { disabled: false };
    const form = { dataset: { messageOne: 'Supprimer cet article ?', messageMany: 'Supprimer ces :count articles ?' } };
    const parts = { '[data-bulk-form]': form, '[data-bulk-all]': all, '[data-bulk-submit]': submit };
    const doc = {
        listeners: {},
        addEventListener(type, fn) { this.listeners[type] = fn; },
        querySelector: (selector) => parts[selector] ?? null,
        querySelectorAll: (selector) => (selector === '[data-bulk-item]' ? items : []),
    };
    initBulkSelect(doc);

    const change = (target) => doc.listeners.change({ target });

    return { items, all, submit, form, change };
}

test('au depart, rien de coche : bouton inactif', () => {
    const t = setup();
    assert.equal(t.submit.disabled, true);
    assert.equal(t.all.checked, false);
    assert.equal(t.all.indeterminate, false);
});

test('un etat deja coche au chargement est repris', () => {
    const t = setup({ checked: [true, false, false] });
    assert.equal(t.submit.disabled, false);
    assert.equal(t.all.indeterminate, true);
});

test('un article coche active le bouton avec le message du singulier', () => {
    const t = setup();
    t.items[0].checked = true;
    t.change(t.items[0]);
    assert.equal(t.submit.disabled, false);
    assert.equal(t.form.dataset.message, 'Supprimer cet article ?');
});

test('plusieurs articles cochés : le message donne leur nombre', () => {
    const t = setup();
    t.items[0].checked = true;
    t.items[2].checked = true;
    t.change(t.items[2]);
    assert.equal(t.form.dataset.message, 'Supprimer ces 2 articles ?');
});

test('tout cocher coche toute la page, puis tout decocher la vide', () => {
    const t = setup();
    t.all.checked = true;
    t.change(t.all);
    assert.deepEqual(t.items.map((item) => item.checked), [true, true, true]);
    assert.equal(t.form.dataset.message, 'Supprimer ces 3 articles ?');

    t.all.checked = false;
    t.change(t.all);
    assert.deepEqual(t.items.map((item) => item.checked), [false, false, false]);
    assert.equal(t.submit.disabled, true);
});

test('la case du haut suit la selection : cochee si tout, indeterminee si une partie', () => {
    const t = setup();
    t.items.forEach((item) => { item.checked = true; });
    t.change(t.items[0]);
    assert.equal(t.all.checked, true);
    assert.equal(t.all.indeterminate, false);

    t.items[1].checked = false;
    t.change(t.items[1]);
    assert.equal(t.all.checked, false);
    assert.equal(t.all.indeterminate, true);
});

test('un autre champ modifie ne change rien', () => {
    const t = setup();
    t.change({ matches: () => false });
    assert.equal(t.submit.disabled, true);
});
