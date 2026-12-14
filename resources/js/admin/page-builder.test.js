import test from 'node:test';
import assert from 'node:assert/strict';
import { applyDesign, buildPayload, mapErrors, pageBuilder } from './page-builder.js';

// Le composant est un objet simple (Alpine l'enveloppe seulement dans le navigateur) :
// on appelle ses methodes directement, avec un faux window / document / fetch.

function builder(overrides = {}) {
    const b = pageBuilder();
    b.saveUrl = '/admin/pages/1/builder';
    b.version = 'v1';
    b.blocks = [
        { uid: 'b5', id: 5, type: 'texte', locked: false, data: { content: 'A' }, mediaId: null },
        { uid: 'b6', id: 6, type: 'texte', locked: false, data: { content: 'B' }, mediaId: null },
    ];

    return Object.assign(b, overrides);
}

function stubBrowser({ confirm = () => true, fetch = null } = {}) {
    const calls = { confirm: 0, reload: 0, fetch: [] };

    globalThis.window = {
        confirm: () => { calls.confirm++; return confirm(); },
        location: { reload: () => { calls.reload++; } },
    };
    globalThis.document = { querySelector: () => null };

    if (fetch) {
        globalThis.fetch = async (url, init) => { calls.fetch.push({ url, init }); return fetch(url, init); };
    }

    return calls;
}

const reply = (status, body) => ({ status, ok: status >= 200 && status < 300, json: async () => body });

// ------------------------------------------------------------ code de suppression : corps du POST

test('n envoie pas le code tant qu aucune suppression n est en attente', () => {
    const b = builder({ requiresDeleteCode: true, deleteCode: '4242', pendingDeletions: 0 });

    assert.equal('delete_code' in b.requestBody(), false);
});

test('envoie le code quand Publication a une suppression en attente', () => {
    const b = builder({ requiresDeleteCode: true, deleteCode: '4242', pendingDeletions: 1 });

    assert.equal(b.requestBody().delete_code, '4242');
});

test('n envoie jamais le code a un Super Admin, meme avec une suppression en attente', () => {
    const b = builder({ requiresDeleteCode: false, deleteCode: '4242', pendingDeletions: 2 });

    assert.equal('delete_code' in b.requestBody(), false);
});

// ------------------------------------------------------------ suppression d'un bloc

test('supprimer un bloc existant demande confirmation et compte une suppression en attente', () => {
    const calls = stubBrowser({ confirm: () => true });
    const b = builder();

    b.remove(0);

    assert.equal(calls.confirm, 1);
    assert.equal(b.pendingDeletions, 1);
    assert.deepEqual(b.blocks.map((block) => block.id), [6]);
    assert.equal(b.dirty, true);
});

test('refuser la confirmation ne supprime rien', () => {
    stubBrowser({ confirm: () => false });
    const b = builder();

    b.remove(0);

    assert.equal(b.pendingDeletions, 0);
    assert.equal(b.blocks.length, 2);
    assert.equal(b.dirty, false);
});

test('supprimer un bloc pas encore enregistre ne demande rien et ne compte pas', () => {
    const calls = stubBrowser();
    const b = builder();
    b.blocks.push({ uid: 'n1', id: null, type: 'citation', locked: false, data: {}, mediaId: null });

    b.remove(2);

    assert.equal(calls.confirm, 0);
    assert.equal(b.pendingDeletions, 0);
    assert.equal(b.blocks.length, 2);
});

test('un bloc verrouille ne se supprime pas', () => {
    const calls = stubBrowser();
    const b = builder();
    b.blocks[0].locked = true;

    b.remove(0);

    assert.equal(calls.confirm, 0);
    assert.equal(b.pendingDeletions, 0);
    assert.equal(b.blocks.length, 2);
});

// ------------------------------------------------------------ enregistrement

test('apres un enregistrement reussi, le code et le compteur de suppressions sont remis a zero', async () => {
    const calls = stubBrowser({ fetch: () => reply(200, { success: true, version: 'v2', blocks: [{ id: 6, type: 'texte', order: 0 }] }) });
    const b = builder({ requiresDeleteCode: true, deleteCode: '4242', pendingDeletions: 1 });
    b.blocks.splice(0, 1);

    await b.save();

    assert.equal(JSON.parse(calls.fetch[0].init.body).delete_code, '4242');
    assert.equal(b.pendingDeletions, 0);
    assert.equal(b.deleteCode, '');
    assert.equal(b.version, 'v2');
    assert.equal(b.statusKind, 'ok');
    assert.equal(b.saving, false);
});

test('un code refuse (422) garde la suppression en attente et affiche le message du serveur', async () => {
    stubBrowser({ fetch: () => reply(422, { errors: { delete_code: ['Code de suppression incorrect.'] } }) });
    const b = builder({ requiresDeleteCode: true, deleteCode: '0000', pendingDeletions: 1 });

    await b.save();

    assert.equal(b.pendingDeletions, 1);
    assert.equal(b.statusKind, 'error');
    assert.equal(b.status, 'Code de suppression incorrect.');
    assert.equal(b.saving, false);
});

test('une version perimee (409) bloque la page et n efface rien', async () => {
    stubBrowser({ fetch: () => reply(409, { code: 'stale' }) });
    const b = builder({ requiresDeleteCode: true, deleteCode: '4242', pendingDeletions: 1 });

    await b.save();

    assert.equal(b.stale, true);
    assert.equal(b.pendingDeletions, 1);
    assert.equal(b.deleteCode, '4242');
});

// ------------------------------------------------------------ ordre et identifiants (bogue du 19/11)

test('un nouveau bloc part sans cle id dans le JSON (contrat dont depend l ordre cote PHP)', () => {
    const payload = JSON.parse(JSON.stringify(buildPayload([
        { id: null, type: 'citation', data: { content: 'x' }, mediaId: null },
        { id: 5, type: 'texte', data: { content: 'A' }, mediaId: null },
        { id: 7, type: 'colonnes', locked: true, data: { secret: 1 } },
    ])));

    assert.equal('id' in payload[0], false);
    assert.equal(payload[1].id, 5);
    assert.deepEqual(payload[2], { id: 7, type: 'colonnes' });
});

test('relie les ids du serveur aux blocs par position quand les types correspondent', async () => {
    stubBrowser({ fetch: () => reply(200, { success: true, blocks: [
        { id: 9, type: 'citation', order: 0 },
        { id: 5, type: 'texte', order: 1 },
    ] }) });
    const b = builder();
    b.blocks = [
        { uid: 'n1', id: null, type: 'citation', locked: false, data: {}, mediaId: null },
        { uid: 'b5', id: 5, type: 'texte', locked: false, data: {}, mediaId: null },
    ];

    await b.save();

    assert.deepEqual(b.blocks.map((block) => block.id), [9, 5]);
    assert.equal(b.dirty, false);
});

test('recharge la page si l ordre ou les types renvoyes par le serveur divergent', async () => {
    const calls = stubBrowser({ fetch: () => reply(200, { success: true, blocks: [
        { id: 5, type: 'texte', order: 0 },
        { id: 9, type: 'citation', order: 1 },
    ] }) });
    const b = builder();
    b.blocks = [
        { uid: 'n1', id: null, type: 'citation', locked: false, data: {}, mediaId: null },
        { uid: 'b5', id: 5, type: 'texte', locked: false, data: {}, mediaId: null },
    ];

    await b.save();

    assert.equal(calls.reload, 1);
    assert.equal(b.blocks[0].id, null);
});

// ------------------------------------------------------------ erreurs et apparence

test('rattache les erreurs de bloc a son uid et les autres a _global', () => {
    const errors = mapErrors({
        'blocks.1.data.content': ['Le contenu est obligatoire.'],
        'blocks.0.id': ['Ce bloc apparait plusieurs fois.'],
        delete_code: ['Code incorrect.'],
    }, ['b5', 'n1']);

    assert.deepEqual(errors.n1, { content: ['Le contenu est obligatoire.'] });
    assert.deepEqual(errors.b5, { id: ['Ce bloc apparait plusieurs fois.'] });
    assert.deepEqual(errors._global, ['Code incorrect.']);
});

test('une valeur d apparence vide retire la cle, et design disparait quand il est vide', () => {
    const data = { content: 'A', design: { align: 'center' } };

    applyDesign(data, 'align', '');

    assert.equal('design' in data, false);
    assert.deepEqual(applyDesign({}, 'align', 'left'), { design: { align: 'left' } });
});
// ------------------------------------------------------------ galerie

const gallery = (items = []) => ({ uid: 'b9', id: 9, type: 'galerie', locked: false, data: { layout: 'grid' }, mediaId: null, mediaItems: items });

test('envoie la liste ordonnee des images d une galerie, alt et legende vides en null', () => {
    const [item] = buildPayload([gallery([{ id: 3, url: '/x.jpg', name: 'x', alt: '', caption: 'Vue' }, { id: 4, alt: 'B', caption: '' }])]);

    assert.deepEqual(item.media_items, [{ id: 3, alt: null, caption: 'Vue' }, { id: 4, alt: 'B', caption: null }]);
});

test('n envoie pas media_items pour un bloc sans liste d images', () => {
    const [item] = buildPayload([{ uid: 'b1', id: 1, type: 'texte', locked: false, data: {}, mediaId: null }]);

    assert.equal(item.media_items, undefined);
});

test('une galerie ajoutee commence avec une liste vide', () => {
    const b = builder({ types: { galerie: { creatable: true, label: 'Galerie', mediaMultiple: true, defaults: { layout: 'grid' } } } });
    stubBrowser();

    b.add('galerie');

    assert.deepEqual(b.current.mediaItems, []);
});

test('reordonne et retire les images d une galerie', () => {
    const b = builder();
    stubBrowser();
    b.blocks = [gallery([{ id: 1 }, { id: 2 }, { id: 3 }])];
    b.selectedUid = 'b9';

    b.moveGalleryItem(0, 1);
    assert.deepEqual(b.current.mediaItems.map((i) => i.id), [2, 1, 3]);

    b.moveGalleryItem(2, 1);
    assert.deepEqual(b.current.mediaItems.map((i) => i.id), [2, 1, 3]);

    b.removeGalleryItem(1);
    assert.deepEqual(b.current.mediaItems.map((i) => i.id), [2, 3]);
    assert.equal(b.dirty, true);
});

test('le selecteur ajoute les nouvelles images sans doublon, ignore les non-images et respecte la limite', () => {
    const b = builder();
    let confirm;
    stubBrowser();
    globalThis.window.MediaPicker = { open: (options) => { confirm = options.onConfirm; } };
    b.blocks = [gallery([{ id: 1 }])];
    b.selectedUid = 'b9';

    b.pickGallery();
    confirm([{ id: 1, mime: 'image/png' }, { id: 2, url: '/2.jpg', name: '2', mime: 'image/jpeg' }, { id: 3, mime: 'application/pdf' }]);

    assert.deepEqual(b.current.mediaItems.map((i) => i.id), [1, 2]);
    assert.equal(b.current.mediaItems[1].alt, '');

    b.current.mediaItems = Array.from({ length: 19 }, (_, i) => ({ id: 100 + i }));
    b.pickGallery();
    confirm([{ id: 7 }, { id: 8 }]);

    assert.equal(b.current.mediaItems.length, 20);
    assert.equal(b.statusKind, 'error');
});

test('un champ showWhen n est visible que si les autres champs ont ces valeurs', () => {
    const b = builder();
    b.blocks = [gallery()];
    b.selectedUid = 'b9';
    const field = { key: 'autoplay', showWhen: { layout: 'carousel' } };

    assert.equal(b.fieldVisible(field), false);
    b.current.data.layout = 'carousel';
    assert.equal(b.fieldVisible(field), true);
    assert.equal(b.fieldVisible({ key: 'layout' }), true);
});

test('remonte l erreur de la liste d images, y compris celle d un element', () => {
    const b = builder();
    b.blocks = [gallery()];
    b.selectedUid = 'b9';
    b.errors = mapErrors({ 'blocks.0.media_items.1.alt': ['Trop long.'] }, ['b9']);

    assert.equal(b.mediaItemsError(), 'Trop long.');
});

// ------------------------------------------------------------ colonnes : enfants rangés par colonne

function columnsBuilder() {
    const b = pageBuilder();
    b.types = {
        colonnes: { label: 'Colonnes', creatable: true, container: 'columns', defaults: { title: '', column_count: 2 }, fields: [] },
        texte: { label: 'Texte', creatable: true, defaults: { title: '', content: '' }, fields: [] },
        bouton: { label: 'Bouton', creatable: true, defaults: { label: '' }, fields: [] },
    };
    b.nestableTypes = ['texte', 'bouton'];
    b.blocks = [b.hydrate({
        id: 3, type: 'colonnes', label: 'Colonnes', locked: false, data: { column_count: 2 },
        children: [
            { id: 11, type: 'texte', label: 'Texte', locked: false, slot_index: 0, data: { content: 'A' } },
            { id: 12, type: 'texte', label: 'Texte', locked: false, slot_index: 1, data: { content: 'B' } },
            { id: 13, type: 'texte', label: 'Texte', locked: false, slot_index: 0, data: { content: 'C' } },
        ],
    })];

    return b;
}

test('un conteneur envoie la liste de ses enfants avec leur colonne, sans les enfants verrouilles', () => {
    const b = columnsBuilder();
    b.blocks[0].children.push({ uid: 'x', id: 99, type: 'inconnu', locked: true, slotIndex: 1, data: {} });
    b.addChild(b.blocks[0], 1, 'bouton');

    const [payload] = JSON.parse(JSON.stringify(buildPayload(b.blocks)));

    assert.deepEqual(payload.children.map((child) => [child.id, child.type, child.slot_index]), [
        [11, 'texte', 0], [12, 'texte', 1], [13, 'texte', 0], [undefined, 'bouton', 1],
    ]);
    assert.equal('id' in payload.children[3], false);
});

test('un bloc sans enfants ne porte pas de cle children', () => {
    const payload = buildPayload([{ id: 5, type: 'texte', locked: false, data: {}, mediaId: null }]);

    assert.equal('children' in payload[0], false);
});

test('les colonnes et les enfants d une colonne se lisent par numero de colonne', () => {
    const b = columnsBuilder();
    const [cols] = b.blocks;

    assert.deepEqual(b.columnSlots(cols), [0, 1]);
    assert.deepEqual(b.slotChildren(cols, 0).map((child) => child.id), [11, 13]);
    assert.deepEqual(b.slotChildren(cols, 1).map((child) => child.id), [12]);
    assert.equal(b.summary(cols), '2 colonne(s) · 3 bloc(s)');
});

test('ajouter un enfant le range dans la colonne, le selectionne et refuse un type non imbricable', () => {
    const b = columnsBuilder();
    const [cols] = b.blocks;

    b.addChild(cols, 1, 'colonnes');
    b.addChild(cols, 1, '');
    assert.equal(cols.children.length, 3);

    b.addChild(cols, 1, 'bouton');
    const added = cols.children.at(-1);

    assert.equal(added.slotIndex, 1);
    assert.equal(added.parentUid, cols.uid);
    assert.equal(b.selectedUid, added.uid);
    assert.equal(b.current, added);
    assert.equal(b.dirty, true);
});

test('deplace un enfant seulement parmi ceux de sa colonne', () => {
    const b = columnsBuilder();
    const [cols] = b.blocks;
    const [a, , c] = cols.children;

    // Descendre A (colonne 0) l'echange avec C, jamais avec B qui est dans la colonne 1.
    b.moveChild(cols, a, 1);
    assert.deepEqual(b.slotChildren(cols, 0).map((child) => child.id), [13, 11]);
    assert.deepEqual(b.slotChildren(cols, 1).map((child) => child.id), [12]);

    // C est maintenant premier : le monter ne change rien.
    b.moveChild(cols, c, -1);
    assert.deepEqual(b.slotChildren(cols, 0).map((child) => child.id), [13, 11]);

    // C redescend, puis ne peut plus descendre (dernier de sa colonne).
    b.moveChild(cols, c, 1);
    assert.deepEqual(b.slotChildren(cols, 0).map((child) => child.id), [11, 13]);
    b.moveChild(cols, c, 1);
    assert.deepEqual(b.slotChildren(cols, 0).map((child) => child.id), [11, 13]);
});

test('retirer un enfant existant demande confirmation et compte une suppression', () => {
    const calls = stubBrowser({ confirm: () => false });
    const b = columnsBuilder();
    const [cols] = b.blocks;

    b.removeChild(cols, cols.children[0]);
    assert.equal(cols.children.length, 3);
    assert.equal(calls.confirm, 1);

    stubBrowser({ confirm: () => true });
    b.selectedUid = cols.children[0].uid;
    b.removeChild(cols, cols.children[0]);

    assert.equal(cols.children.length, 2);
    assert.equal(b.pendingDeletions, 1);
    assert.equal(b.selectedUid, cols.uid);
});

test('les erreurs d un enfant sont rattachees a son uid, celles du conteneur a son bloc', () => {
    const errors = mapErrors({
        'blocks.0.children.1.data.content': ['Requis.'],
        'blocks.0.children.0.media_items': ['Choisissez une image.'],
        'blocks.0.data.column_count': ['Trop petit.'],
    }, ['b3'], [['b11', 'b12']]);

    assert.deepEqual(errors.b12, { content: ['Requis.'] });
    assert.deepEqual(errors.b11, { media_items: ['Choisissez une image.'] });
    assert.deepEqual(errors.b3, { column_count: ['Trop petit.'] });
});

test('apres enregistrement, les ids des enfants crees sont relus par colonne et par position', async () => {
    stubBrowser({ fetch: () => reply(200, { success: true, version: 'v2', blocks: [{
        id: 3, type: 'colonnes', order: 0, children: [
            { id: 11, type: 'texte', slot_index: 0, order: 0 },
            { id: 13, type: 'texte', slot_index: 0, order: 1 },
            { id: 12, type: 'texte', slot_index: 1, order: 0 },
            { id: 40, type: 'bouton', slot_index: 1, order: 1 },
        ],
    }] }) });
    const b = columnsBuilder();
    b.addChild(b.blocks[0], 1, 'bouton');

    await b.save();

    assert.deepEqual(b.blocks[0].children.map((child) => child.id), [11, 12, 13, 40]);
    assert.equal(b.dirty, false);
});

test('recharge la page si le nombre d enfants renvoyes par colonne diverge', async () => {
    const calls = stubBrowser({ fetch: () => reply(200, { success: true, blocks: [{
        id: 3, type: 'colonnes', order: 0, children: [{ id: 11, type: 'texte', slot_index: 0, order: 0 }],
    }] }) });
    const b = columnsBuilder();

    await b.save();

    assert.equal(calls.reload, 1);
});

// ------------------------------------------------------------ accordeon : items (logique, sans interface)

function accordionBuilder() {
    const b = pageBuilder();
    b.types = {
        accordeon: { label: 'Accordéon', creatable: true, container: 'accordion', defaults: { title: '' }, fields: [] },
        colonnes: { label: 'Colonnes', creatable: true, container: 'columns', defaults: { title: '', column_count: 2 }, fields: [] },
        texte: { label: 'Texte', creatable: true, defaults: { title: '', content: '' }, fields: [] },
    };
    b.blocks = [b.hydrate({
        id: 7, type: 'accordeon', label: 'Accordéon', locked: false, data: { title: 'FAQ' },
        children: [
            {
                id: 21, type: 'accordeon_item', label: 'Item', locked: false, slot_index: 0, data: { title: 'Q1' },
                children: [{ id: 31, type: 'texte', label: 'Texte', locked: false, slot_index: 0, data: { content: 'R1' } }],
            },
            { id: 22, type: 'accordeon_item', label: 'Item', locked: false, slot_index: 1, data: { title: 'Q2' }, children: [] },
        ],
    })];

    return b;
}

// Le serveur renvoie aussi le contenu de chaque item : l'item 21 du jeu d'essai porte le texte 31.
const savedItems = (ids) => ({ success: true, version: 'v2', blocks: [{
    id: 7, type: 'accordeon', order: 0,
    children: ids.map((id, position) => ({
        id, type: 'accordeon_item', slot_index: position, order: position,
        children: id === 21 ? [{ id: 31, type: 'texte', slot_index: 0, order: 0 }] : [],
    })),
}] });

test('un accordeon se distingue des colonnes et des blocs simples', () => {
    const b = accordionBuilder();

    assert.equal(b.isAccordion(b.blocks[0]), true);
    assert.equal(b.isAccordion({ type: 'colonnes', locked: false }), false);
    assert.equal(b.isAccordion({ type: 'texte', locked: false }), false);
    assert.equal(b.isAccordion({ type: 'accordeon', locked: true }), false);
});

test('un accordeon envoie ses items avec leur position et leur contenu', () => {
    const b = accordionBuilder();
    const [payload] = buildPayload(b.blocks);

    assert.deepEqual(payload.children.map((item) => [item.id, item.type, item.slot_index, item.data.title]), [
        [21, 'accordeon_item', 0, 'Q1'], [22, 'accordeon_item', 1, 'Q2'],
    ]);
    // Le contenu de chaque item est la liste complete et ordonnee de ses blocs editables.
    assert.deepEqual(payload.children.map((item) => item.children.map((content) => content.id)), [[31], []]);
});

test('ajouter un item le place en dernier, le selectionne et le numerote', () => {
    const b = accordionBuilder();
    const [accordion] = b.blocks;

    b.addItem(accordion);
    const added = accordion.children.at(-1);

    assert.equal(accordion.children.length, 3);
    assert.equal(added.type, 'accordeon_item');
    assert.equal(added.id, null);
    assert.equal(added.parentUid, accordion.uid);
    assert.equal(added.slotIndex, 2);
    assert.deepEqual(added.data, { title: '' });
    assert.deepEqual(added.children, []);
    assert.equal(b.selectedUid, added.uid);
    assert.equal(b.current, added);
    assert.equal(b.dirty, true);
});

test('un nouvel item part sans cle id, avec sa position', () => {
    const b = accordionBuilder();
    b.addItem(b.blocks[0]);

    const added = JSON.parse(JSON.stringify(buildPayload(b.blocks)))[0].children.at(-1);

    assert.equal('id' in added, false);
    assert.equal(added.slot_index, 2);
    assert.deepEqual(added.data, { title: '' });
});

test('un accordeon refuse un item de plus que la limite du serveur', () => {
    const b = accordionBuilder();
    const [accordion] = b.blocks;

    while (accordion.children.length < 60) b.addItem(accordion);
    b.addItem(accordion);

    assert.equal(accordion.children.length, 60);
});

test('deplace un item et renumerote les positions', () => {
    const b = accordionBuilder();
    const [accordion] = b.blocks;
    const [first, second] = accordion.children;

    b.moveItem(accordion, first, 1);
    assert.deepEqual(accordion.children.map((item) => [item.id, item.slotIndex]), [[22, 0], [21, 1]]);
    assert.deepEqual(buildPayload(b.blocks)[0].children.map((item) => [item.id, item.slot_index]), [[22, 0], [21, 1]]);

    // Le dernier ne descend pas, le premier ne monte pas.
    b.moveItem(accordion, first, 1);
    b.moveItem(accordion, second, -1);
    assert.deepEqual(accordion.children.map((item) => item.id), [22, 21]);
});

test('retirer un item existant demande confirmation, compte une suppression et renumerote', () => {
    const calls = stubBrowser({ confirm: () => false });
    const b = accordionBuilder();
    const [accordion] = b.blocks;

    b.removeItem(accordion, accordion.children[0]);
    assert.equal(accordion.children.length, 2);
    assert.equal(calls.confirm, 1);
    assert.equal(b.pendingDeletions, 0);

    stubBrowser({ confirm: () => true });
    b.selectedUid = accordion.children[0].uid;
    b.removeItem(accordion, accordion.children[0]);

    assert.deepEqual(accordion.children.map((item) => [item.id, item.slotIndex]), [[22, 0]]);
    assert.equal(b.pendingDeletions, 1);
    assert.equal(b.selectedUid, accordion.uid);
});

test('retirer un item pas encore enregistre ne demande rien et ne compte pas', () => {
    const calls = stubBrowser();
    const b = accordionBuilder();
    const [accordion] = b.blocks;

    b.addItem(accordion);
    b.removeItem(accordion, accordion.children.at(-1));

    assert.equal(calls.confirm, 0);
    assert.equal(b.pendingDeletions, 0);
    assert.equal(accordion.children.length, 2);
});

test('apres enregistrement, les ids des items crees sont relus par position', async () => {
    stubBrowser({ fetch: () => reply(200, savedItems([21, 22, 23])) });
    const b = accordionBuilder();
    b.addItem(b.blocks[0]);

    await b.save();

    assert.deepEqual(b.blocks[0].children.map((item) => item.id), [21, 22, 23]);
    assert.equal(b.dirty, false);
});

test('apres un deplacement et un enregistrement, chaque item garde son id', async () => {
    stubBrowser({ fetch: () => reply(200, savedItems([22, 21])) });
    const b = accordionBuilder();
    b.moveItem(b.blocks[0], b.blocks[0].children[0], 1);

    await b.save();

    assert.deepEqual(b.blocks[0].children.map((item) => item.id), [22, 21]);
});

test('recharge la page si le nombre d items renvoyes diverge', async () => {
    const calls = stubBrowser({ fetch: () => reply(200, savedItems([21])) });
    const b = accordionBuilder();

    await b.save();

    assert.equal(calls.reload, 1);
});

test('les erreurs d un item remontent sur la carte de l accordeon', () => {
    const b = accordionBuilder();
    const [accordion] = b.blocks;
    b.errors = mapErrors({ 'blocks.0.children.1.data.title': ['Le titre est obligatoire.'] }, [accordion.uid], [accordion.children.map((item) => item.uid)]);

    assert.deepEqual(b.errors.b22, { title: ['Le titre est obligatoire.'] });
    assert.equal(b.containerError(accordion), 'Le titre est obligatoire.');
});

test('le resume d un accordeon compte ses items', () => {
    const b = accordionBuilder();

    assert.equal(b.summary(b.blocks[0]), '2 item(s) · FAQ');
});

// ------------------------------------------------------------ accordeon : interface (lot 2c)

function accordionWithItemFields() {
    const b = accordionBuilder();
    b.types.accordeon.itemFields = [{ key: 'title', type: 'text', label: 'Titre de l\'item', required: true, max: 255 }];

    return b;
}

test('un item affiche les champs d item declares par son accordeon', () => {
    const b = accordionWithItemFields();
    b.selectedUid = b.blocks[0].children[0].uid;

    assert.deepEqual(b.fields.map((field) => field.key), ['title']);
    assert.equal(b.currentIsItem, true);
});

test('un item sans champs declares n affiche aucun champ', () => {
    const b = accordionBuilder();
    b.selectedUid = b.blocks[0].children[0].uid;

    assert.deepEqual(b.fields, []);
});

test('un accordeon ou un bloc simple n est pas un item', () => {
    const b = accordionWithItemFields();
    b.selectedUid = b.blocks[0].uid;

    assert.equal(b.currentIsItem, false);
    assert.deepEqual(b.fields, []);
});

test('le titre d un item se modifie dans ses donnees et salit la page', () => {
    const b = accordionWithItemFields();
    const item = b.blocks[0].children[0];
    b.selectedUid = item.uid;
    item.data.title = 'Nouvelle question';

    assert.deepEqual(buildPayload(b.blocks)[0].children[0].data, { title: 'Nouvelle question' });
});

test('l aide du contenu d un item compte ses blocs de contenu', () => {
    const b = accordionWithItemFields();
    b.selectedUid = b.blocks[0].children[0].uid;

    assert.match(b.itemContentHint, /1 bloc/);
});

test('la limite d items est exposee a la vue', () => {
    assert.equal(pageBuilder().maxItems, 60);
});

test('un accordeon n est pas un conteneur de colonnes', () => {
    const b = accordionBuilder();

    assert.equal(b.isContainer(b.blocks[0]), false);
    assert.equal(b.isContainer(b.hydrate({ id: 8, type: 'colonnes', label: 'Colonnes', locked: false, data: { column_count: 2 }, children: [] })), true);
});

// ------------------------------------------------------------ asterisque du media (lot H3g)

test('le media est obligatoire par defaut : asterisque affiche', () => {
    const b = builder({
        types: { banniere_hero: { media: true, mediaOptionalWhen: { fond: 'uni' } } },
        blocks: [{ uid: 'h1', id: 1, type: 'banniere_hero', locked: false, data: { fond: 'image' }, mediaId: null }],
    });
    b.selectedUid = 'h1';

    assert.equal(b.mediaRequired, true);
});

test('le media devient facultatif quand le fond est uni : plus d asterisque', () => {
    const b = builder({
        types: { banniere_hero: { media: true, mediaOptionalWhen: { fond: 'uni' } } },
        blocks: [{ uid: 'h1', id: 1, type: 'banniere_hero', locked: false, data: { fond: 'uni' }, mediaId: null }],
    });
    b.selectedUid = 'h1';

    assert.equal(b.mediaRequired, false);
});
