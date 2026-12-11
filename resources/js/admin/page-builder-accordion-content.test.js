import test from 'node:test';
import assert from 'node:assert/strict';
import { buildPayload, mapErrors, pageBuilder } from './page-builder.js';

// Lot 2d-1 : contenu des items d'accordeon (logique seule, sans interface).
// Profondeur : racine > accordeon > item > feuille.

function contentBuilder() {
    const b = pageBuilder();
    b.saveUrl = '/admin/pages/1/builder';
    b.version = 'v1';
    b.nestableTypes = ['texte', 'bouton'];
    b.types = {
        accordeon: { label: 'Accordéon', creatable: true, container: 'accordion', defaults: { title: '' }, fields: [] },
        colonnes: { label: 'Colonnes', creatable: true, container: 'columns', defaults: { title: '', column_count: 2 }, fields: [] },
        texte: { label: 'Texte', creatable: true, defaults: { title: '', content: '' }, fields: [] },
        bouton: { label: 'Bouton', creatable: true, defaults: { label: '', url: '' }, fields: [] },
    };
    b.blocks = [b.hydrate({
        id: 7, type: 'accordeon', label: 'Accordéon', locked: false, data: { title: 'FAQ' },
        children: [
            {
                id: 21, type: 'accordeon_item', label: 'Item', locked: false, slot_index: 0, data: { title: 'Q1' },
                children: [
                    { id: 31, type: 'texte', label: 'Texte', locked: false, data: { content: 'R1' } },
                    { id: 32, type: 'texte', label: 'Texte', locked: false, data: { content: 'R2' } },
                    { id: 33, type: 'inconnu', label: 'Inconnu', locked: true },
                ],
            },
            { id: 22, type: 'accordeon_item', label: 'Item', locked: false, slot_index: 1, data: { title: 'Q2' }, children: [] },
        ],
    })];

    return b;
}

const stubBrowser = ({ confirm = () => true, fetch = null } = {}) => {
    const calls = { confirm: 0, reload: 0, bodies: [] };
    globalThis.window = { confirm: () => { calls.confirm++; return confirm(); }, location: { reload: () => { calls.reload++; } } };
    globalThis.document = { querySelector: () => null };
    if (fetch) globalThis.fetch = async (url, init) => { calls.bodies.push(JSON.parse(init.body)); return fetch(); };

    return calls;
};

const reply = (status, body) => ({ status, ok: status >= 200 && status < 300, json: async () => body });

/** Reponse serveur : ids des items et, pour chacun, ids de ses contenus. */
const saved = (items) => ({ success: true, version: 'v2', blocks: [{
    id: 7, type: 'accordeon', order: 0,
    children: items.map(([id, contents], position) => ({
        id, type: 'accordeon_item', slot_index: position, order: position,
        children: contents.map((contentId, order) => ({ id: contentId, type: 'texte', slot_index: 0, order })),
    })),
}] });

// ------------------------------------------------------------ envoi

test('un item envoie ses contenus editables dans l ordre, sans les contenus verrouilles', () => {
    const [payload] = JSON.parse(JSON.stringify(buildPayload(contentBuilder().blocks)));
    const [first, second] = payload.children;

    assert.deepEqual(first.children.map((content) => [content.id, content.type, content.data.content]), [
        [31, 'texte', 'R1'], [32, 'texte', 'R2'],
    ]);
    assert.deepEqual(second.children, []);
});

test('un contenu envoye ne porte pas de colonne', () => {
    const [payload] = JSON.parse(JSON.stringify(buildPayload(contentBuilder().blocks)));

    assert.equal(payload.children[0].children.some((content) => 'slot_index' in content), false);
});

test('les enfants d une colonne ne portent toujours pas de cle children', () => {
    const b = contentBuilder();
    b.blocks = [b.hydrate({
        id: 3, type: 'colonnes', locked: false, data: { column_count: 2 },
        children: [{ id: 11, type: 'texte', locked: false, slot_index: 0, data: { content: 'A' } }],
    })];
    const [payload] = JSON.parse(JSON.stringify(buildPayload(b.blocks)));

    assert.equal('children' in payload.children[0], false);
});

// ------------------------------------------------------------ recherche, ajout, deplacement, retrait

test('un contenu d item se retrouve par son uid', () => {
    const b = contentBuilder();
    const content = b.blocks[0].children[0].children[1];

    assert.equal(b.find(content.uid), content);
    assert.equal(b.find('absent'), null);
});

test('ajouter un contenu le place en dernier, le rattache a l item, le selectionne et salit la page', () => {
    const b = contentBuilder();
    const item = b.blocks[0].children[0];

    b.addItemContent(item, 'bouton');
    const added = item.children.at(-1);

    assert.equal(added.type, 'bouton');
    assert.equal(added.id, null);
    assert.equal(added.parentUid, item.uid);
    assert.equal(b.selectedUid, added.uid);
    assert.equal(b.current, added);
    assert.equal(b.dirty, true);
});

test('un item refuse un type non imbricable, un conteneur, un type vide et un bloc qui n est pas un item', () => {
    const b = contentBuilder();
    const [accordion] = b.blocks;
    const item = accordion.children[0];

    b.addItemContent(item, 'colonnes');
    b.addItemContent(item, 'accordeon');
    b.addItemContent(item, '');
    b.addItemContent(item, 'inconnu');
    b.addItemContent(accordion, 'texte');

    assert.equal(item.children.length, 3);
    assert.equal(accordion.children.length, 2);
    assert.equal(b.dirty, false);
});

test('un item refuse un contenu de plus que la limite du serveur', () => {
    const b = contentBuilder();
    const item = b.blocks[0].children[1];

    for (let i = 0; i < 70; i++) b.addItemContent(item, 'texte');

    assert.equal(item.children.length, 60);
});

test('deplace un contenu dans son item et ignore les bords', () => {
    const b = contentBuilder();
    const item = b.blocks[0].children[0];
    const [r1, r2] = item.children;

    b.moveItemContent(item, r1, -1);
    assert.deepEqual(item.children.slice(0, 2).map((c) => c.id), [31, 32]);
    assert.equal(b.dirty, false);

    b.moveItemContent(item, r1, 1);
    assert.deepEqual(item.children.slice(0, 2).map((c) => c.id), [32, 31]);
    assert.equal(b.dirty, true);
    assert.equal(r2.parentUid, item.uid);
});

test('un contenu verrouille ne bloque pas le deplacement des contenus editables', () => {
    const b = contentBuilder();
    const item = b.blocks[0].children[0];

    b.moveItemContent(item, item.children[1], -1);
    const sent = buildPayload(b.blocks)[0].children[0].children.map((c) => c.id);

    assert.deepEqual(sent, [32, 31]);
});

test('retirer un contenu existant demande confirmation, compte une suppression et reselectionne l item', () => {
    const calls = stubBrowser();
    const b = contentBuilder();
    const item = b.blocks[0].children[0];
    b.selectedUid = item.children[0].uid;

    b.removeItemContent(item, item.children[0]);

    assert.equal(calls.confirm, 1);
    assert.equal(b.pendingDeletions, 1);
    assert.deepEqual(item.children.map((c) => c.id), [32, 33]);
    assert.equal(b.selectedUid, item.uid);
    assert.equal(b.dirty, true);
});

test('refuser la confirmation ne retire aucun contenu', () => {
    stubBrowser({ confirm: () => false });
    const b = contentBuilder();
    const item = b.blocks[0].children[0];

    b.removeItemContent(item, item.children[0]);

    assert.equal(item.children.length, 3);
    assert.equal(b.pendingDeletions, 0);
    assert.equal(b.dirty, false);
});

test('retirer un contenu pas encore enregistre ne demande rien et ne compte pas', () => {
    const calls = stubBrowser();
    const b = contentBuilder();
    const item = b.blocks[0].children[1];
    b.addItemContent(item, 'texte');

    b.removeItemContent(item, item.children[0]);

    assert.equal(calls.confirm, 0);
    assert.equal(b.pendingDeletions, 0);
    assert.equal(item.children.length, 0);
});

test('retirer un item compte une suppression et le contenu part avec lui', () => {
    stubBrowser();
    const b = contentBuilder();
    const [accordion] = b.blocks;

    b.removeItem(accordion, accordion.children[0]);

    assert.equal(b.pendingDeletions, 1);
    assert.equal(JSON.parse(JSON.stringify(buildPayload(b.blocks)))[0].children.length, 1);
});

// ------------------------------------------------------------ erreurs

test('une erreur de contenu remonte sur son uid et sur la carte de l accordeon', () => {
    const b = contentBuilder();
    const [accordion] = b.blocks;
    const item = accordion.children[0];
    const errors = mapErrors(
        { 'blocks.0.children.0.children.1.data.content': ['Le contenu est obligatoire.'] },
        [accordion.uid],
        [accordion.children.map((child) => child.uid)],
        [[[31, 32].map((id) => b.find(`b${id}`).uid), []]],
    );

    assert.deepEqual(errors.b32, { content: ['Le contenu est obligatoire.'] });
    b.errors = errors;
    assert.equal(b.containerError(accordion), 'Le contenu est obligatoire.');
    assert.equal(b.containerError(item), 'Le contenu est obligatoire.');
});

test('une erreur de type d un contenu est rangee sous le champ type', () => {
    const errors = mapErrors({ 'blocks.0.children.0.children.0.type': ['Type refuse.'] }, ['b7'], [['b21']], [[['b31']]]);

    assert.deepEqual(errors.b31, { type: ['Type refuse.'] });
});

test('une erreur de contenu sans uid connu va dans _global, et celle d un item reste sur l item', () => {
    const errors = mapErrors({
        'blocks.0.children.0.children.5.data.content': ['Inconnu.'],
        'blocks.0.children.1.data.title': ['Titre requis.'],
    }, ['b7'], [['b21', 'b22']], [[['b31'], []]]);

    assert.deepEqual(errors._global, ['Inconnu.']);
    assert.deepEqual(errors.b22, { title: ['Titre requis.'] });
});

test('save() envoie un 422 de contenu a la bonne carte et selectionne ce contenu', async () => {
    stubBrowser({ fetch: () => reply(422, { errors: { 'blocks.0.children.0.children.0.data.content': ['Trop long.'] } }) });
    const b = contentBuilder();

    await b.save();

    assert.deepEqual(b.errors.b31, { content: ['Trop long.'] });
    assert.equal(b.selectedUid, 'b31');
    assert.equal(b.fieldError('content'), 'Trop long.');
});

// ------------------------------------------------------------ apres enregistrement

test('apres enregistrement, les ids des contenus crees sont relus par item et par position', async () => {
    stubBrowser({ fetch: () => reply(200, saved([[21, [31, 32, 41]], [22, [42]]])) });
    const b = contentBuilder();
    const [accordion] = b.blocks;
    b.addItemContent(accordion.children[0], 'texte');
    b.addItemContent(accordion.children[1], 'texte');

    await b.save();

    assert.deepEqual(accordion.children[0].children.map((c) => c.id), [31, 32, 33, 41]);
    assert.deepEqual(accordion.children[1].children.map((c) => c.id), [42]);
    assert.equal(b.dirty, false);
});

test('apres un deplacement de contenu et un enregistrement, chaque contenu garde son id', async () => {
    stubBrowser({ fetch: () => reply(200, saved([[21, [32, 31]], [22, []]])) });
    const b = contentBuilder();
    const item = b.blocks[0].children[0];
    b.moveItemContent(item, item.children[0], 1);

    await b.save();

    assert.deepEqual(item.children.filter((c) => !c.locked).map((c) => c.id), [32, 31]);
});

test('un contenu deplace d un item a l autre n est pas possible : il faut le recreer', () => {
    const b = contentBuilder();
    const [first, second] = b.blocks[0].children;

    b.moveItemContent(second, first.children[0], 1);

    assert.equal(first.children.length, 3);
    assert.equal(second.children.length, 0);
});

test('recharge la page si le nombre de contenus renvoyes pour un item diverge', async () => {
    const calls = stubBrowser({ fetch: () => reply(200, saved([[21, [31]], [22, []]])) });
    const b = contentBuilder();

    await b.save();

    assert.equal(calls.reload, 1);
});

test('un item sans contenu envoye et sans contenu renvoye reste aligne', async () => {
    const calls = stubBrowser({ fetch: () => reply(200, saved([[21, [31, 32]], [22, []]])) });
    const b = contentBuilder();

    await b.save();

    assert.equal(calls.reload, 0);
    assert.equal(b.dirty, false);
});

test('le media d un contenu est remis a zero apres enregistrement', async () => {
    stubBrowser({ fetch: () => reply(200, saved([[21, [31, 32]], [22, []]])) });
    const b = contentBuilder();
    b.blocks[0].children[0].children[0].mediaId = 55;

    await b.save();

    assert.equal(b.blocks[0].children[0].children[0].mediaId, null);
});

// ------------------------------------------------------------ cas limites (issus des mutations de controle)

test('deplacer le contenu d un item dans un autre item qui a deja du contenu ne change rien', () => {
    const b = contentBuilder();
    const [first, second] = b.blocks[0].children;
    b.addItemContent(second, 'texte');
    b.dirty = false;

    b.moveItemContent(second, first.children[0], 1);

    assert.equal(first.children.length, 3);
    assert.equal(second.children.length, 1);
    assert.equal(b.dirty, false);
});

test('deplacer le dernier contenu editable vers le bas ne change rien, meme suivi d un bloc verrouille', () => {
    const b = contentBuilder();
    const item = b.blocks[0].children[0];

    b.moveItemContent(item, item.children[1], 1);

    assert.deepEqual(item.children.map((c) => c.id), [31, 32, 33]);
    assert.equal(b.dirty, false);
});

test('un deplacement saute les blocs verrouilles : il echange avec le contenu editable voisin', () => {
    const b = contentBuilder();
    const item = b.blocks[0].children[0];
    item.children = [item.children[0], item.children[2], item.children[1]];

    b.moveItemContent(item, item.children[0], 1);

    assert.deepEqual(item.children.map((c) => c.id), [32, 33, 31]);
    assert.deepEqual(buildPayload(b.blocks)[0].children[0].children.map((c) => c.id), [32, 31]);
});

test('un contenu verrouille ne se retire pas', () => {
    const calls = stubBrowser();
    const b = contentBuilder();
    const item = b.blocks[0].children[0];

    b.removeItemContent(item, item.children[2]);

    assert.equal(item.children.length, 3);
    assert.equal(calls.confirm, 0);
    assert.equal(b.pendingDeletions, 0);
    assert.equal(b.dirty, false);
});

// ------------------------------------------------------------ lot 2d-2 : inspecteur (etat expose a la vue)

test('un contenu d item se distingue d un enfant de colonne, d un item et d un bloc racine', () => {
    const b = contentBuilder();
    const [accordion] = b.blocks;
    const item = accordion.children[0];
    b.blocks.push(b.hydrate({
        id: 3, type: 'colonnes', locked: false, data: { column_count: 2 },
        children: [{ id: 11, type: 'texte', locked: false, slot_index: 0, data: { content: 'A' } }],
    }));
    const flags = (uid) => { b.selectedUid = uid; return [b.currentIsItem, b.currentIsItemContent, b.currentIsColumnChild]; };

    assert.deepEqual(flags(accordion.uid), [false, false, false]);
    assert.deepEqual(flags(item.uid), [true, false, false]);
    assert.deepEqual(flags(item.children[0].uid), [false, true, false]);
    assert.deepEqual(flags('b11'), [false, false, true]);
    assert.deepEqual(flags(null), [false, false, false]);
});

test('un contenu d item affiche les champs de son propre type', () => {
    const b = contentBuilder();
    b.types.texte.fields = [{ key: 'content', label: 'Contenu' }];
    b.types.accordeon.itemFields = [{ key: 'title', label: 'Titre' }];
    b.selectedUid = b.blocks[0].children[0].children[0].uid;

    assert.deepEqual(b.fields.map((field) => field.key), ['content']);
});

test('l aide du contenu d un item compte ses blocs, enregistre ou non', () => {
    const b = contentBuilder();
    const [accordion] = b.blocks;
    b.selectedUid = accordion.children[0].uid;
    assert.match(b.itemContentHint, /2 bloc\(s\)/);

    b.addItem(accordion);
    assert.match(b.itemContentHint, /0 bloc\(s\)/);
    assert.doesNotMatch(b.itemContentHint, /Enregistrez/);
});

test('l aide d un item compte aussi ses blocs verrouilles et le dit', () => {
    const b = contentBuilder();
    b.selectedUid = b.blocks[0].children[0].uid;

    assert.match(b.itemContentHint, /1 de type inconnu, conservé tel quel/);
});

test('l aide du contenu est vide hors d un item', () => {
    const b = contentBuilder();
    b.selectedUid = b.blocks[0].uid;

    assert.equal(b.itemContentHint, '');
});

test('retirer un item dont un contenu est selectionne reselectionne l accordeon', () => {
    stubBrowser();
    const b = contentBuilder();
    const [accordion] = b.blocks;
    b.selectedUid = accordion.children[0].children[1].uid;

    b.removeItem(accordion, accordion.children[0]);

    assert.equal(b.selectedUid, accordion.uid);
    assert.equal(b.current, accordion);
});

test('retirer un item ne change pas la selection d un autre item', () => {
    stubBrowser();
    const b = contentBuilder();
    const [accordion] = b.blocks;
    b.selectedUid = accordion.children[1].uid;

    b.removeItem(accordion, accordion.children[0]);

    assert.equal(b.selectedUid, 'b22');
});

test('la limite de contenus par item est exposee a la vue', () => {
    assert.equal(pageBuilder().maxItemContents, 60);
});
