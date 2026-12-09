import test from 'node:test';
import assert from 'node:assert/strict';
import { addPdfOption, buildPdfFormData, mapPdfErrors, pageBuilder } from './page-builder.js';

// Envoi d'un PDF depuis le Page Builder (logique seule, sans DOM) : meme methode que page-builder.test.js,
// le composant est un objet simple, on appelle ses methodes avec un faux window / document / fetch.

const reply = (status, body) => ({ status, ok: status >= 200 && status < 300, json: async () => body });
const pdf = (name = 'rapport.pdf', content = '%PDF-1.4') => new File([content], name, { type: 'application/pdf' });

function stubBrowser(fetch = async () => reply(500, {})) {
    const calls = [];

    globalThis.window = { addEventListener() {}, confirm: () => true, location: { reload() {} } };
    globalThis.document = { querySelector: (selector) => (selector.includes('csrf-token') ? { content: 'jeton' } : null) };
    globalThis.fetch = async (url, init) => { calls.push({ url, init }); return fetch(url, init); };

    return calls;
}

function pdfBuilder(overrides = {}) {
    const b = pageBuilder();
    b.types = {
        pdf: {
            label: 'PDF',
            creatable: true,
            defaults: { title: '', pdf_document_id: '' },
            fields: [{ key: 'pdf_document_id', type: 'select', options: [{ value: '', label: '-- Choisir --' }] }],
        },
        texte: { label: 'Texte', creatable: true, defaults: { content: '' }, fields: [] },
    };
    b.pdfUploadUrl = '/admin/pages/1/builder/pdf';
    b.pdfLimits = { maxCount: 3, maxFileBytes: 1000000 };
    b.blocks = [
        { uid: 'b5', id: 5, type: 'pdf', locked: false, data: { title: '', pdf_document_id: '' }, mediaId: null },
        { uid: 'b6', id: 6, type: 'texte', locked: false, data: { content: 'B' }, mediaId: null },
    ];
    b.selectedUid = 'b5';

    return Object.assign(b, overrides);
}

// ------------------------------------------------------------ fonctions pures

test('le formulaire d envoi porte le titre, les fichiers et le filigrane', () => {
    const form = buildPdfFormData('Rapport annuel', [pdf('a.pdf'), pdf('b.pdf')], true);

    assert.equal(form.get('pdf_title'), 'Rapport annuel');
    assert.deepEqual(form.getAll('pdfs[]').map((file) => file.name), ['a.pdf', 'b.pdf']);
    assert.equal(form.get('apply_watermark'), '1');
});

test('le filigrane refuse est envoye explicitement a 0', () => {
    assert.equal(buildPdfFormData('T', [pdf()], false).get('apply_watermark'), '0');
});

test('les erreurs du serveur sont rangees par zone du formulaire', () => {
    const files = [pdf('a.pdf'), pdf('b.pdf')];
    const errors = mapPdfErrors({
        pdf_title: ['Le titre du document est obligatoire.'],
        pdfs: ['Choisissez au moins un fichier PDF.'],
        'pdfs.1': ['Le champ pdfs.1 doit etre un fichier PDF.'],
        apply_watermark: ['Valeur invalide.'],
        autre: ['Inconnue.'],
    }, files);

    assert.deepEqual(errors.title, ['Le titre du document est obligatoire.']);
    assert.deepEqual(errors.files, ['Choisissez au moins un fichier PDF.', 'Le champ b.pdf doit etre un fichier PDF.']);
    assert.deepEqual(errors.watermark, ['Valeur invalide.']);
    assert.deepEqual(errors._global, ['Inconnue.']);
});

test('une erreur de fichier sans son indice dans le message recoit le nom du fichier', () => {
    const errors = mapPdfErrors({ 'pdfs.0': ['Trop lourd.'] }, [pdf('gros.pdf')]);

    assert.deepEqual(errors.files, ['gros.pdf : Trop lourd.']);
});

test('ajoute une option une seule fois, meme si l id arrive en texte', () => {
    const field = { options: [{ value: '', label: '-- Choisir --' }] };

    addPdfOption(field, { value: 12, label: 'Rapport' });
    addPdfOption(field, { value: '12', label: 'Rapport' });

    assert.deepEqual(field.options.map((option) => option.value), ['', 12]);
});

test('cree la liste d options si le champ n en a pas', () => {
    const field = {};

    addPdfOption(field, { value: 3, label: 'Statuts' });

    assert.deepEqual(field.options, [{ value: 3, label: 'Statuts' }]);
});

// ------------------------------------------------------------ affichage et configuration

test('le formulaire d envoi n est propose que pour un bloc pdf editable avec une URL d envoi', () => {
    assert.equal(pdfBuilder().showsPdfUpload, true);
    assert.equal(pdfBuilder({ pdfUploadUrl: '' }).showsPdfUpload, false);
    assert.equal(pdfBuilder({ selectedUid: 'b6' }).showsPdfUpload, false);
    assert.equal(pdfBuilder({ selectedUid: null }).showsPdfUpload, false);

    const locked = pdfBuilder();
    locked.blocks[0].locked = true;
    assert.equal(locked.showsPdfUpload, false);
});

test('init lit l URL d envoi, les limites et le filigrane par defaut', () => {
    stubBrowser();
    const b = pageBuilder();
    b.$root = { dataset: { config: JSON.stringify({
        types: {}, blocks: [], saveUrl: '/s', pdfUploadUrl: '/p', pdfMaxCount: 10, pdfMaxFileBytes: 41943040, pdfWatermarkDefault: true,
    }) } };

    b.init();

    assert.equal(b.pdfUploadUrl, '/p');
    assert.deepEqual(b.pdfLimits, { maxCount: 10, maxFileBytes: 41943040 });
    assert.equal(b.pdfUpload.watermark, true);
});

test('sans configuration d envoi, le formulaire reste inactif', () => {
    stubBrowser();
    const b = pageBuilder();
    b.$root = { dataset: { config: JSON.stringify({ types: {}, blocks: [], saveUrl: '/s' }) } };

    b.init();

    assert.equal(b.pdfUploadUrl, '');
    assert.equal(b.pdfUpload.watermark, false);
});

// ------------------------------------------------------------ choix des fichiers

test('retient les PDF choisis et propose le nom du premier comme titre', () => {
    const b = pdfBuilder();

    b.setPdfFiles([pdf('Rapport 2026.pdf'), pdf('Annexe.pdf')]);

    assert.deepEqual(b.pdfUpload.files.map((file) => file.name), ['Rapport 2026.pdf', 'Annexe.pdf']);
    assert.equal(b.pdfUpload.title, 'Rapport 2026');
    assert.deepEqual(b.pdfUpload.errors, {});
});

test('ne remplace pas un titre deja saisi', () => {
    const b = pdfBuilder();
    b.pdfUpload.title = 'Mon titre';

    b.setPdfFiles([pdf('autre.pdf')]);

    assert.equal(b.pdfUpload.title, 'Mon titre');
});

test('refuse un fichier qui n est pas un PDF, sans perdre les bons', () => {
    const b = pdfBuilder();

    b.setPdfFiles([pdf('ok.pdf'), new File(['x'], 'photo.png', { type: 'image/png' })]);

    assert.deepEqual(b.pdfUpload.files.map((file) => file.name), ['ok.pdf']);
    assert.match(b.pdfUpload.errors.files[0], /photo\.png/);
});

test('refuse un fichier trop lourd et le depassement du nombre maximal', () => {
    const b = pdfBuilder();

    b.setPdfFiles([{ name: 'gros.pdf', type: 'application/pdf', size: 5000000 }, pdf('a.pdf'), pdf('b.pdf')]);
    b.setPdfFiles([pdf('c.pdf'), pdf('d.pdf')]);

    assert.deepEqual(b.pdfUpload.files.map((file) => file.name), ['a.pdf', 'b.pdf', 'c.pdf']);
    assert.match(b.pdfUpload.errors.files[0], /d\.pdf/);
});

test('retire un fichier de la liste', () => {
    const b = pdfBuilder();
    b.setPdfFiles([pdf('a.pdf'), pdf('b.pdf')]);

    b.removePdfFile(0);

    assert.deepEqual(b.pdfUpload.files.map((file) => file.name), ['b.pdf']);
});

test('changer de bloc remet le formulaire d envoi a zero', () => {
    const b = pdfBuilder({ pdfWatermarkDefault: true });
    b.setPdfFiles([pdf('a.pdf')]);

    b.select('b6');

    assert.deepEqual(b.pdfUpload.files, []);
    assert.equal(b.pdfUpload.title, '');
    assert.equal(b.pdfUpload.watermark, true);
});

// ------------------------------------------------------------ envoi

test('n envoie rien sans titre ni fichier et le dit', async () => {
    const calls = stubBrowser();
    const b = pdfBuilder();

    await b.uploadPdf();

    assert.equal(calls.length, 0);
    assert.equal(b.pdfUpload.errors.title.length, 1);
    assert.equal(b.pdfUpload.errors.files.length, 1);
});

test('un envoi reussi ajoute le document, le selectionne et salit la page', async () => {
    const calls = stubBrowser(async () => reply(201, { document: { value: 12, label: 'Rapport 2026' } }));
    const b = pdfBuilder();
    b.setPdfFiles([pdf('Rapport 2026.pdf')]);
    b.pdfUpload.watermark = true;

    await b.uploadPdf();

    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/admin/pages/1/builder/pdf');
    assert.equal(calls[0].init.method, 'POST');
    assert.equal(calls[0].init.headers['X-CSRF-TOKEN'], 'jeton');
    assert.equal(calls[0].init.headers.Accept, 'application/json');
    assert.equal('Content-Type' in calls[0].init.headers, false);
    assert.ok(calls[0].init.body instanceof FormData);
    assert.equal(calls[0].init.body.get('pdf_title'), 'Rapport 2026');
    assert.equal(calls[0].init.body.get('apply_watermark'), '1');

    assert.equal(b.blocks[0].data.pdf_document_id, 12);
    assert.deepEqual(b.types.pdf.fields[0].options.map((option) => option.value), ['', 12]);
    assert.equal(b.dirty, true);
    assert.equal(b.statusKind, 'ok');
    assert.match(b.status, /Rapport 2026/);
    assert.deepEqual(b.pdfUpload.files, []);
    assert.equal(b.pdfUpload.busy, false);
});

test('un envoi refuse (422) affiche les erreurs et ne touche pas au bloc', async () => {
    stubBrowser(async () => reply(422, { errors: { pdf_title: ['Titre trop long.'], 'pdfs.0': ['Le champ pdfs.0 doit etre un PDF.'] } }));
    const b = pdfBuilder();
    b.setPdfFiles([pdf('a.pdf')]);

    await b.uploadPdf();

    assert.deepEqual(b.pdfUpload.errors.title, ['Titre trop long.']);
    assert.deepEqual(b.pdfUpload.errors.files, ['Le champ a.pdf doit etre un PDF.']);
    assert.equal(b.blocks[0].data.pdf_document_id, '');
    assert.equal(b.dirty, false);
    assert.equal(b.statusKind, 'error');
    assert.equal(b.pdfUpload.files.length, 1);
    assert.equal(b.pdfUpload.busy, false);
});

for (const [status, motif] of [[413, /volumineux/], [419, /Session expir/], [403, /refus/], [429, /patientez/], [500, /Erreur 500/]]) {
    test(`l erreur ${status} est expliquee et conserve les fichiers choisis`, async () => {
        stubBrowser(async () => reply(status, {}));
        const b = pdfBuilder();
        b.setPdfFiles([pdf('a.pdf')]);

        await b.uploadPdf();

        assert.match(b.status, motif);
        assert.equal(b.statusKind, 'error');
        assert.equal(b.blocks[0].data.pdf_document_id, '');
        assert.equal(b.pdfUpload.files.length, 1);
        assert.equal(b.pdfUpload.busy, false);
    });
}

test('une panne reseau est signalee et deverrouille le bouton', async () => {
    stubBrowser(async () => { throw new TypeError('reseau'); });
    const b = pdfBuilder();
    b.setPdfFiles([pdf('a.pdf')]);

    await b.uploadPdf();

    assert.match(b.status, /seau/);
    assert.equal(b.statusKind, 'error');
    assert.equal(b.pdfUpload.busy, false);
});

test('un envoi deja en cours bloque un second envoi', async () => {
    const calls = stubBrowser(async () => reply(201, { document: { value: 1, label: 'X' } }));
    const b = pdfBuilder();
    b.setPdfFiles([pdf('a.pdf')]);
    b.pdfUpload.busy = true;

    await b.uploadPdf();

    assert.equal(calls.length, 0);
});

test('le document va au bloc qui a lance l envoi meme si la selection change pendant l attente', async () => {
    let release;
    stubBrowser(() => new Promise((resolve) => { release = () => resolve(reply(201, { document: { value: 9, label: 'Z' } })); }));
    const b = pdfBuilder();
    b.setPdfFiles([pdf('z.pdf')]);

    const pending = b.uploadPdf();
    b.select('b6');
    release();
    await pending;

    assert.equal(b.blocks[0].data.pdf_document_id, 9);
    assert.equal(b.blocks[1].data.pdf_document_id, undefined);
});

test('n envoie rien quand le bloc courant n est pas un bloc pdf', async () => {
    const calls = stubBrowser(async () => reply(201, { document: { value: 1, label: 'X' } }));
    const b = pdfBuilder();
    b.setPdfFiles([pdf('a.pdf')]);
    b.selectedUid = 'b6';

    await b.uploadPdf();

    assert.equal(calls.length, 0);
    assert.equal(b.blocks[0].data.pdf_document_id, '');
});
