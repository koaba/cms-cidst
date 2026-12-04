import test from 'node:test';
import assert from 'node:assert/strict';
import { checkIncoming, formatMo, isPdf, messageFor } from './pdf-upload-rules.js';

const Mo = 1024 * 1024;
const pdf = (name, size = 1 * Mo) => ({ name, size, type: 'application/pdf' });

test('reconnait un PDF par son type ou par son extension', () => {
    assert.equal(isPdf({ name: 'a.bin', type: 'application/pdf' }), true);
    assert.equal(isPdf({ name: 'RAPPORT.PDF', type: '' }), true);
    assert.equal(isPdf({ name: 'photo.jpg', type: 'image/jpeg' }), false);
});

test('accepte les PDF dans les limites', () => {
    const { accepted, rejected } = checkIncoming({ files: [pdf('a.pdf'), pdf('b.pdf')], maxCount: 10, maxFileBytes: 40 * Mo });
    assert.equal(accepted.length, 2);
    assert.equal(rejected.length, 0);
});

test('accepte un fichier exactement a la limite de poids et refuse un octet de plus', () => {
    const limite = 40 * Mo;
    assert.equal(checkIncoming({ files: [pdf('a.pdf', limite)], maxFileBytes: limite }).accepted.length, 1);
    const { rejected } = checkIncoming({ files: [pdf('a.pdf', limite + 1)], maxFileBytes: limite });
    assert.deepEqual(rejected.map((r) => r.reason), ['taille']);
});

test('refuse un fichier qui n est pas un PDF', () => {
    const { accepted, rejected } = checkIncoming({ files: [{ name: 'photo.jpg', size: 10, type: 'image/jpeg' }] });
    assert.equal(accepted.length, 0);
    assert.deepEqual(rejected.map((r) => r.reason), ['type']);
});

test('tient compte des fichiers deja retenus pour le nombre maximal', () => {
    const { accepted, rejected } = checkIncoming({ existingCount: 9, files: [pdf('a.pdf'), pdf('b.pdf')], maxCount: 10 });
    assert.deepEqual(accepted.map((f) => f.name), ['a.pdf']);
    assert.deepEqual(rejected.map((r) => [r.name, r.reason]), [['b.pdf', 'nombre']]);
});

test('sans limite (0), rien n est refuse pour le poids ou le nombre', () => {
    const { accepted } = checkIncoming({ files: [pdf('a.pdf', 500 * Mo), pdf('b.pdf')], maxCount: 0, maxFileBytes: 0 });
    assert.equal(accepted.length, 2);
});

test('un fichier trop lourd ne consomme pas de place dans le nombre maximal', () => {
    const { accepted, rejected } = checkIncoming({
        files: [pdf('gros.pdf', 50 * Mo), pdf('ok.pdf')],
        maxCount: 1,
        maxFileBytes: 40 * Mo,
    });
    assert.deepEqual(accepted.map((f) => f.name), ['ok.pdf']);
    assert.deepEqual(rejected.map((r) => r.reason), ['taille']);
});

test('formate les Mo a la francaise', () => {
    assert.equal(formatMo(40 * Mo), '40');
    assert.equal(formatMo(42.5 * Mo), '42,5');
});

test('les messages nomment le fichier et la limite', () => {
    const opts = { maxCount: 10, maxFileBytes: 40 * Mo };
    assert.match(messageFor({ name: 'a.pdf', reason: 'taille', size: 42 * Mo }, opts), /a\.pdf.*42 Mo.*40 Mo/);
    assert.match(messageFor({ name: 'b.jpg', reason: 'type', size: 1 }, opts), /b\.jpg.*pas un fichier PDF/);
    assert.match(messageFor({ name: 'c.pdf', reason: 'nombre', size: 1 }, opts), /c\.pdf.*10 fichiers/);
});