/**
 * Page Builder (admin) : logique uniquement.
 * Les classes Tailwind vivent dans la vue Blade : le scan Tailwind ne lit pas resources/js.
 */

import { checkIncoming, messageFor } from './pdf-upload-rules.js';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const clone = (value) => JSON.parse(JSON.stringify(value));

/** Meme limite que le serveur (BlockSyncService::MAX_GALLERY_ITEMS). */
export const MAX_GALLERY_ITEMS = 20;

/** Meme limite que le serveur (SaveBuilderRequest : blocks.*.children max 60). */
export const MAX_ACCORDION_ITEMS = 60;

/** Meme limite que le serveur (SaveBuilderRequest : blocks.*.children.*.children max 60). */
export const MAX_ITEM_CONTENTS = 60;

/** Type interne des items d'un accordeon (jamais propose dans la palette). */
const ITEM_TYPE = 'accordeon_item';

/** Corps d'un bloc editable (racine ou enfant) tel que le serveur l'attend. */
function leafPayload(block) {
    return {
        id: block.id ?? undefined,
        type: block.type,
        data: block.data,
        media_id: block.mediaId ?? undefined,
        media_items: block.mediaItems?.map(({ id, alt, caption }) => ({ id, alt: alt || null, caption: caption || null })),
    };
}

/**
 * Blocs verrouilles : id et type seulement. Nouveaux blocs : sans id.
 * Un conteneur (colonnes) envoie la liste complete de ses enfants editables, chacun avec sa colonne ;
 * un enfant verrouille n'est jamais envoye : le serveur le conserve tel quel.
 * Un accordeon envoie ses items, numerotes par leur position ; chaque item envoie la liste complete
 * et ordonnee de ses contenus editables (sans colonne : le serveur les range tous dans la colonne 0).
 * Un contenu verrouille n'est jamais envoye : le serveur le conserve tel quel.
 */
export function buildPayload(blocks) {
    return blocks.map((block) => {
        if (block.locked) return { id: block.id, type: block.type };

        const payload = leafPayload(block);

        if (Array.isArray(block.children)) {
            payload.children = block.children
                .filter((child) => !child.locked)
                .map((child, position) => {
                    const entry = { ...leafPayload(child), slot_index: child.type === ITEM_TYPE ? position : child.slotIndex };

                    if (child.type === ITEM_TYPE && Array.isArray(child.children)) {
                        entry.children = child.children.filter((content) => !content.locked).map(leafPayload);
                    }

                    return entry;
                });
        }

        return payload;
    });
}

/**
 * Convertit les erreurs Laravel (`blocks.N.data.champ`, `blocks.N.id`,
 * `blocks.N.children.M.data.champ`, `blocks.N.children.M.children.K.data.champ`...) en
 * { uid: { champ: [messages] }, _global: [messages] }.
 * `childUids[N][M]` est l'uid du M-ieme enfant envoye du bloc N ;
 * `contentUids[N][M][K]` celui du K-ieme contenu envoye de l'item M du bloc N.
 */
export function mapErrors(errors, uids, childUids = [], contentUids = []) {
    const out = {};

    for (const [key, messages] of Object.entries(errors)) {
        const content = key.match(/^blocks\.(\d+)\.children\.(\d+)\.children\.(\d+)\.(?:data\.)?(.+)$/);
        const child = content ? null : key.match(/^blocks\.(\d+)\.children\.(\d+)\.(?:data\.)?(.+)$/);
        const match = content ?? child ?? key.match(/^blocks\.(\d+)\.(?:data\.)?(.+)$/);
        let uid = null;
        let field = null;

        if (content) {
            uid = contentUids[Number(content[1])]?.[Number(content[2])]?.[Number(content[3])];
            field = content[4];
        } else if (child) {
            uid = childUids[Number(child[1])]?.[Number(child[2])];
            field = child[3];
        } else if (match) {
            uid = uids[Number(match[1])];
            field = match[2];
        }

        if (!uid) {
            (out._global ??= []).push(...messages);
            continue;
        }

        ((out[uid] ??= {})[field] ??= []).push(...messages);
    }

    return out;
}

/** Etat vide du formulaire d'envoi d'un PDF (un seul formulaire, remis a zero a chaque changement de bloc). */
function emptyPdfUpload(watermark = false) {
    return { title: '', files: [], watermark, busy: false, errors: {} };
}

/**
 * Corps multipart de l'envoi d'un PDF (route admin.pages.builder.pdf.store).
 * Le filigrane est toujours envoye, a 1 ou 0 : le serveur ne le devine pas.
 */
export function buildPdfFormData(title, files, watermark) {
    const form = new FormData();
    form.append('pdf_title', title);
    files.forEach((file) => form.append('pdfs[]', file));
    form.append('apply_watermark', watermark ? '1' : '0');

    return form;
}

/**
 * Range les erreurs Laravel de l'envoi par zone du formulaire : title, files, watermark, _global.
 * Une erreur `pdfs.N` cite le fichier par son nom plutot que par son indice.
 */
export function mapPdfErrors(errors, files = []) {
    const out = {};

    for (const [key, messages] of Object.entries(errors)) {
        const indexed = key.match(/^pdfs\.(\d+)(?:\..+)?$/);
        let zone = '_global';
        let list = messages;

        if (key === 'pdf_title') {
            zone = 'title';
        } else if (key === 'pdfs') {
            zone = 'files';
        } else if (key === 'apply_watermark') {
            zone = 'watermark';
        } else if (indexed) {
            const index = Number(indexed[1]);
            const name = files[index]?.name;
            zone = 'files';
            if (name) {
                list = messages.map((message) => (message.includes(`pdfs.${index}`) ? message.replaceAll(`pdfs.${index}`, name) : `${name} : ${message}`));
            }
        }

        (out[zone] ??= []).push(...list);
    }

    return out;
}

/** Ajoute un document a la liste du champ « Document PDF », une seule fois (l'id peut arriver en texte). */
export function addPdfOption(field, document) {
    field.options ??= [];

    if (!field.options.some((option) => String(option.value) === String(document.value))) {
        field.options.push({ value: document.value, label: document.label });
    }
}

/** Message d'un envoi refuse hors validation (422 traite a part). */
function pdfUploadFailure(status) {
    switch (status) {
        case 413: return 'Fichier trop volumineux pour le serveur : le PDF n\u2019a pas été envoyé.';
        case 419: return 'Session expirée : rechargez la page (vos modifications ne sont pas enregistrées).';
        case 403: return 'Accès refusé : le PDF n\u2019a pas été envoyé.';
        case 429: return 'Trop d\u2019envois en peu de temps : patientez une minute puis réessayez.';
        default: return `Erreur ${status} : le PDF n'a pas été envoyé.`;
    }
}

/**
 * Applique une option d'apparence sur data.design.
 * Une valeur vide retire la cle, et design disparait quand il devient vide :
 * le serveur remplace data.design en bloc a chaque sauvegarde.
 */
export function applyDesign(data, key, value) {
    const design = { ...(data.design ?? {}) };

    if (value === '' || value === null || value === undefined) {
        delete design[key];
    } else {
        design[key] = value;
    }

    if (Object.keys(design).length === 0) {
        delete data.design;
    } else {
        data.design = design;
    }

    return data;
}

export function pageBuilder() {
    return {
        types: {},
        nestableTypes: [],
        saveUrl: '',
        blocks: [],
        selectedUid: null,
        errors: {},
        dirty: false,
        saving: false,
        status: '',
        statusKind: 'idle',
        dragIndex: null,
        paletteType: null,
        seq: 0,
        maxItems: MAX_ACCORDION_ITEMS,
        maxItemContents: MAX_ITEM_CONTENTS,
        version: null,
        stale: false,
        requiresDeleteCode: false,
        deleteCode: '',
        pendingDeletions: 0,
        pdfUploadUrl: '',
        pdfLimits: { maxCount: 0, maxFileBytes: 0 },
        pdfWatermarkDefault: false,
        pdfUpload: emptyPdfUpload(),

        init() {
            const config = JSON.parse(this.$root.dataset.config);
            this.types = config.types;
            this.nestableTypes = config.nestableTypes ?? [];
            this.saveUrl = config.saveUrl;
            this.version = config.version ?? null;
            this.requiresDeleteCode = config.requiresDeleteCode ?? false;
            this.pdfUploadUrl = config.pdfUploadUrl ?? '';
            this.pdfLimits = { maxCount: config.pdfMaxCount ?? 0, maxFileBytes: config.pdfMaxFileBytes ?? 0 };
            this.pdfWatermarkDefault = !!config.pdfWatermarkDefault;
            this.resetPdfUpload();
            this.blocks = config.blocks.map((raw) => this.hydrate(raw));

            window.addEventListener('beforeunload', (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        },

        hydrate(raw, parentUid = null) {
            return {
                uid: `b${raw.id}`,
                id: raw.id,
                type: raw.type,
                label: raw.label,
                locked: raw.locked,
                childrenCount: raw.childrenCount ?? 0,
                media: raw.media ?? null,
                mediaId: null,
                mediaItems: raw.mediaItems ?? null,
                parentUid,
                slotIndex: raw.slot_index ?? null,
                children: Array.isArray(raw.children) ? raw.children.map((child) => this.hydrate(child, `b${raw.id}`)) : null,
                data: raw.locked ? {} : { ...clone(this.types[raw.type]?.defaults ?? {}), ...(raw.data ?? {}) },
            };
        },

        /** Un nouveau bloc vide du type donne (racine ou enfant). */
        newBlock(type, parentUid = null, slotIndex = null) {
            const definition = this.types[type];

            return {
                uid: `n${++this.seq}`,
                id: null,
                type,
                label: definition.label,
                locked: false,
                childrenCount: 0,
                media: null,
                mediaId: null,
                mediaItems: definition.mediaMultiple ? [] : null,
                parentUid,
                slotIndex,
                children: definition.container ? [] : null,
                data: clone(definition.defaults),
            };
        },

        get palette() {
            return Object.entries(this.types)
                .filter(([, definition]) => definition.creatable)
                .map(([type, definition]) => ({ type, label: definition.label }));
        },

        get current() {
            return this.find(this.selectedUid);
        },

        /** Bloc racine, enfant d'un conteneur ou contenu d'un item, par uid. */
        find(uid) {
            const walk = (list) => {
                for (const block of list) {
                    if (block.uid === uid) return block;
                    const found = Array.isArray(block.children) ? walk(block.children) : null;
                    if (found) return found;
                }

                return null;
            };

            return walk(this.blocks);
        },

        /** Bloc conteneur de colonnes : il porte des enfants rangés par colonne (l'accordéon a sa propre zone). */
        isContainer(block) {
            return !block.locked && Array.isArray(block.children) && !this.isAccordion(block);
        },

        /** Bloc accordeon : ses enfants sont des items, numerotes par leur position. */
        isAccordion(block) {
            return !block.locked && this.types[block.type]?.container === 'accordion';
        },

        renumberItems(accordion) {
            accordion.children.forEach((item, index) => { item.slotIndex = index; });
        },

        addItem(accordion) {
            if (accordion.children.length >= MAX_ACCORDION_ITEMS) return;

            const item = {
                uid: `n${++this.seq}`,
                id: null,
                type: ITEM_TYPE,
                label: 'Item d\'accordéon',
                locked: false,
                childrenCount: 0,
                media: null,
                mediaId: null,
                mediaItems: null,
                parentUid: accordion.uid,
                slotIndex: accordion.children.length,
                children: [],
                data: { title: '' },
            };

            accordion.children.push(item);
            this.selectedUid = item.uid;
            this.markDirty();
        },

        moveItem(accordion, item, delta) {
            const from = accordion.children.indexOf(item);
            const to = from + delta;
            if (from < 0 || to < 0 || to >= accordion.children.length) return;

            [accordion.children[from], accordion.children[to]] = [accordion.children[to], accordion.children[from]];
            this.renumberItems(accordion);
            this.markDirty();
        },

        removeItem(accordion, item) {
            if (item.id && !window.confirm('Supprimer cet item et son contenu ? La suppression sera appliquée à l\'enregistrement.')) return;

            if (item.id) this.pendingDeletions++;
            accordion.children.splice(accordion.children.indexOf(item), 1);
            this.renumberItems(accordion);
            if (this.selectedUid === item.uid || (item.children ?? []).some((content) => content.uid === this.selectedUid)) this.selectedUid = accordion.uid;
            this.markDirty();
        },

        /** Contenus editables d'un item (les blocs verrouilles ne se touchent pas ici). */
        itemContents(item) {
            return (item.children ?? []).filter((content) => !content.locked);
        },

        addItemContent(item, type) {
            if (item.type !== ITEM_TYPE || !Array.isArray(item.children)) return;
            if (!type || !this.nestableTypes.includes(type) || !this.types[type]) return;
            if (this.itemContents(item).length >= MAX_ITEM_CONTENTS) return;

            const content = this.newBlock(type, item.uid, null);
            item.children.push(content);
            this.selectedUid = content.uid;
            this.markDirty();
        },

        /** Deplace un contenu parmi les contenus editables de son item (jamais d'un item a l'autre). */
        moveItemContent(item, content, delta) {
            const editable = this.itemContents(item);
            const target = editable[editable.indexOf(content) + delta];
            if (editable.indexOf(content) < 0 || !target) return;

            const a = item.children.indexOf(content);
            const b = item.children.indexOf(target);
            [item.children[a], item.children[b]] = [item.children[b], item.children[a]];
            this.markDirty();
        },

        removeItemContent(item, content) {
            const index = item.children?.indexOf(content) ?? -1;
            if (index < 0 || content.locked) return;
            if (content.id && !window.confirm('Supprimer ce bloc ? La suppression sera appliquée à l\'enregistrement.')) return;

            if (content.id) this.pendingDeletions++;
            item.children.splice(index, 1);
            if (this.selectedUid === content.uid) this.selectedUid = item.uid;
            this.markDirty();
        },

        /** Types que l'on peut ranger dans une colonne, avec leur libelle. */
        get nestablePalette() {
            return this.nestableTypes.filter((type) => this.types[type]).map((type) => ({ type, label: this.types[type].label }));
        },

        /** Numeros des colonnes d'un conteneur : 0 a column_count - 1. */
        columnSlots(block) {
            const count = Math.min(6, Math.max(0, Number(block.data.column_count) || 0));
            return Array.from({ length: count }, (_, index) => index);
        },

        /** Enfants d'une colonne, dans leur ordre. */
        slotChildren(block, slot) {
            return block.children.filter((child) => child.slotIndex === slot);
        },

        /** Colonnes proposees pour deplacer l'enfant courant. */
        get siblingSlots() {
            const parent = this.current?.parentUid ? this.find(this.current.parentUid) : null;
            return parent ? this.columnSlots(parent) : [];
        },

        addChild(parent, slot, type) {
            if (!type || !this.nestableTypes.includes(type) || !this.types[type]) return;

            const child = this.newBlock(type, parent.uid, slot);
            parent.children.push(child);
            this.selectedUid = child.uid;
            this.markDirty();
        },

        moveChild(parent, child, delta) {
            const siblings = this.slotChildren(parent, child.slotIndex);
            const target = siblings[siblings.indexOf(child) + delta];
            if (!target) return;

            const a = parent.children.indexOf(child);
            const b = parent.children.indexOf(target);
            [parent.children[a], parent.children[b]] = [parent.children[b], parent.children[a]];
            this.markDirty();
        },

        removeChild(parent, child) {
            if (child.id && !window.confirm('Supprimer ce bloc ? La suppression sera appliquée à l\'enregistrement.')) return;

            if (child.id) this.pendingDeletions++;
            parent.children.splice(parent.children.indexOf(child), 1);
            if (this.selectedUid === child.uid) this.selectedUid = parent.uid;
            this.markDirty();
        },

        /** Erreur d'un conteneur ou de l'un de ses enfants (affichee sur la carte du conteneur). */
        containerError(block) {
            const own = this.blockError(block.uid);
            if (own) return own;

            return (block.children ?? []).map((child) => this.containerError(child)).find(Boolean) ?? '';
        },

        get fields() {
            if (!this.current || this.current.locked) return [];

            if (this.currentIsItem) {
                return this.types[this.find(this.current.parentUid)?.type]?.itemFields ?? [];
            }

            return this.types[this.current.type]?.fields ?? [];
        },

        /** Le bloc courant est-il un item d'accordeon (type interne, absent de la palette) ? */
        get currentIsItem() {
            return this.current?.type === ITEM_TYPE;
        },

        /** Le bloc courant est-il un contenu d'item (un bloc range dans un item d'accordeon) ? */
        get currentIsItemContent() {
            return !!this.current?.parentUid && this.find(this.current.parentUid)?.type === ITEM_TYPE;
        },

        /** Le bloc courant est-il un enfant d'un bloc colonnes ? */
        get currentIsColumnChild() {
            return !!this.current?.parentUid && !this.currentIsItem && !this.currentIsItemContent;
        },

        /** Aide sous le titre d'un item : nombre de blocs modifiables, et de blocs que le Builder conserve tels quels. */
        get itemContentHint() {
            if (!this.currentIsItem) return '';

            const editable = this.itemContents(this.current).length;
            const locked = (this.current.children ?? []).length - editable;

            return `Contenu : ${editable} bloc(s)${locked > 0 ? `, plus ${locked} de type inconnu, conservé${locked > 1 ? 's' : ''} tel quel` : ''}.`;
        },

        /** « image » ou « video » : nature du media unique du bloc courant. */
        get mediaKind() {
            return this.types[this.current?.type]?.mediaKind ?? 'image';
        },

        /** Le selecteur de media est-il utile pour ce bloc ? (video : seulement avec la source « upload »). */
        get showsMedia() {
            const definition = this.types[this.current?.type];
            if (!this.current || this.current.locked || !definition?.media) return false;

            return Object.entries(definition.mediaWhen ?? {}).every(([key, value]) => this.current.data[key] === value);
        },

        /** Le media est-il obligatoire a la creation ? Non quand `mediaOptionalWhen` correspond (ex. banniere a fond uni). */
        get mediaRequired() {
            const when = this.types[this.current?.type]?.mediaOptionalWhen ?? {};
            const keys = Object.keys(when);

            return !(keys.length > 0 && keys.every((key) => this.current.data[key] === when[key]));
        },

        /** Le bloc courant est-il une galerie (liste d'images) ? */
        get showsGallery() {
            return !!this.current && !this.current.locked && Array.isArray(this.current.mediaItems);
        },

        /** Un champ a `showWhen` n'est affiche que si les autres champs ont ces valeurs. */
        fieldVisible(field) {
            return Object.entries(field.showWhen ?? {}).every(([key, value]) => this.current?.data[key] === value);
        },

        get designFields() {
            return this.current && !this.current.locked ? (this.types[this.current.type]?.design?.fields ?? []) : [];
        },

        designValue(key) {
            return this.current?.data.design?.[key] ?? '';
        },

        setDesign(key, value) {
            if (this.current) applyDesign(this.current.data, key, value);
        },

        summary(block) {
            const clip = (text, max = 90) => {
                const value = String(text ?? '').trim();
                return value.length > max ? `${value.slice(0, max)}…` : value;
            };

            if (block.locked) {
                return block.childrenCount > 0 ? `${block.childrenCount} bloc(s) imbriqué(s)` : 'Bloc complexe';
            }

            const data = block.data;
            switch (block.type) {
                case 'texte': return clip(data.title || data.content);
                case 'banniere_hero': return clip(data.titre);
                case 'image': return clip(data.alt || block.media?.name);
                case 'video': return clip(data.title || (data.source_type === 'url' ? data.url : block.media?.name));
                case 'galerie': return `${block.mediaItems?.length ?? 0} image(s) · ${data.layout === 'carousel' ? 'carrousel' : 'grille'}`;
                case 'pdf': return clip(data.title || this.types.pdf?.fields.find((f) => f.key === 'pdf_document_id')?.options.find((o) => String(o.value) === String(data.pdf_document_id))?.label);
                case 'colonnes': return `${data.column_count} colonne(s) · ${block.children?.length ?? 0} bloc(s)${data.title ? ` · ${clip(data.title, 40)}` : ''}`;
                case 'accordeon': return `${block.children?.length ?? 0} item(s)${data.title ? ` · ${clip(data.title, 40)}` : ''}`;
                case 'bouton': return clip(data.label);
                case 'citation': return clip(data.content);
                case 'separateur': return data.style === 'epais' ? 'Trait épais' : 'Trait fin';
                default: return '';
            }
        },

        select(uid) {
            if (uid !== this.selectedUid) this.resetPdfUpload();
            this.selectedUid = uid;
        },

        /** Le formulaire d'envoi n'a de sens que pour un bloc pdf editable, une fois l'URL d'envoi connue. */
        get showsPdfUpload() {
            return !!this.pdfUploadUrl && !!this.current && !this.current.locked && this.current.type === 'pdf';
        },

        /** Champ « Document PDF » : sa liste d'options est partagee par tous les blocs pdf. */
        get pdfField() {
            return this.types.pdf?.fields.find((field) => field.key === 'pdf_document_id') ?? null;
        },

        resetPdfUpload() {
            this.pdfUpload = emptyPdfUpload(this.pdfWatermarkDefault);
        },

        /** Ajoute les PDF choisis (type, poids et nombre controles comme sur les autres formulaires) ; le titre part du nom du premier. */
        setPdfFiles(list) {
            const { accepted, rejected } = checkIncoming({
                existingCount: this.pdfUpload.files.length,
                files: Array.from(list ?? []),
                ...this.pdfLimits,
            });

            this.pdfUpload.files = [...this.pdfUpload.files, ...accepted];
            this.pdfUpload.errors = rejected.length > 0 ? { files: rejected.map((item) => messageFor(item, this.pdfLimits)) } : {};

            if (this.pdfUpload.title.trim() === '' && accepted.length > 0) {
                this.pdfUpload.title = accepted[0].name.replace(/\.pdf$/i, '');
            }
        },

        removePdfFile(index) {
            this.pdfUpload.files.splice(index, 1);
        },

        /**
         * Envoie les PDF choisis (requete separee de l'enregistrement JSON) puis selectionne le document cree.
         * Le document n'est lie au bloc qu'a l'enregistrement de la page.
         */
        async uploadPdf() {
            const block = this.current;
            const form = this.pdfUpload;

            if (!this.showsPdfUpload || form.busy) return;

            const errors = {};
            if (form.title.trim() === '') errors.title = ['Le titre du document est obligatoire.'];
            if (form.files.length === 0) errors.files = ['Choisissez au moins un fichier PDF.'];
            if (Object.keys(errors).length > 0) {
                form.errors = errors;
                return;
            }

            form.busy = true;
            form.errors = {};
            this.setStatus('Envoi du PDF…', 'info');

            try {
                const response = await fetch(this.pdfUploadUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body: buildPdfFormData(form.title.trim(), form.files, form.watermark),
                });
                const body = await response.json().catch(() => ({}));

                if (response.status === 201 && body.document) {
                    this.applyUploadedPdf(block, body.document);
                } else if (response.status === 422) {
                    form.errors = mapPdfErrors(body.errors ?? {}, form.files);
                    this.setStatus('Le PDF n\u2019a pas été envoyé : corrigez les erreurs signalées.', 'error');
                } else {
                    this.setStatus(pdfUploadFailure(response.status), 'error');
                }
            } catch {
                this.setStatus('Échec réseau : le PDF n\u2019a pas été envoyé.', 'error');
            } finally {
                form.busy = false;
            }
        },

        /** Le document existe deja cote serveur : on l'offre a tous les blocs pdf et on le selectionne dans celui-ci. */
        applyUploadedPdf(block, document) {
            if (this.pdfField) addPdfOption(this.pdfField, document);

            block.data.pdf_document_id = document.value;
            this.resetPdfUpload();
            this.markDirty();
            this.setStatus(`Document « ${document.label} » envoyé et sélectionné. Enregistrez la page pour le lier au bloc.`, 'ok');
        },

        pickMedia() {
            const block = this.current;
            if (!block || !window.MediaPicker) return;

            const kind = this.mediaKind;

            window.MediaPicker.open({
                mode: 'single',
                accept: kind === 'video' ? 'video/mp4,video/webm' : 'image/*',
                onConfirm: ([item]) => {
                    if (!item) return;

                    if (item.mime && !item.mime.startsWith(`${kind}/`)) {
                        this.setStatus(kind === 'video' ? 'Ce fichier n\u2019est pas une vid\u00e9o.' : 'Ce fichier n\u2019est pas une image.', 'error');
                        return;
                    }

                    block.media = { id: item.id, url: item.url, name: item.name };
                    block.mediaId = item.id;
                    this.markDirty();
                },
            });
        },

        pickGallery() {
            const block = this.current;
            if (!block || !window.MediaPicker || !Array.isArray(block.mediaItems)) return;

            window.MediaPicker.open({
                mode: 'multiple',
                accept: 'image/*',
                onConfirm: (items) => {
                    const known = new Set(block.mediaItems.map((item) => item.id));
                    const fresh = items.filter((item) => !known.has(item.id) && (!item.mime || item.mime.startsWith('image/')));
                    const room = MAX_GALLERY_ITEMS - block.mediaItems.length;

                    block.mediaItems.push(...fresh.slice(0, room).map((item) => ({ id: item.id, url: item.url, name: item.name, alt: '', caption: '' })));

                    if (fresh.length > 0) this.markDirty();
                    if (fresh.length > room) {
                        this.setStatus(`Une galerie contient au plus ${MAX_GALLERY_ITEMS} images : les suivantes n\u2019ont pas \u00e9t\u00e9 ajout\u00e9es.`, 'error');
                    }
                },
            });
        },

        moveGalleryItem(index, delta) {
            const list = this.current?.mediaItems;
            const target = index + delta;
            if (!list || target < 0 || target >= list.length) return;

            const [item] = list.splice(index, 1);
            list.splice(target, 0, item);
            this.markDirty();
        },

        removeGalleryItem(index) {
            this.current?.mediaItems?.splice(index, 1);
            this.markDirty();
        },

        /** Premiere erreur de la liste d'images (`media_items`, `media_items.N.alt`...). */
        mediaItemsError() {
            const errors = this.errors[this.selectedUid] ?? {};
            const key = Object.keys(errors).find((name) => name === 'media_items' || name.startsWith('media_items.'));

            return key ? (errors[key][0] ?? '') : '';
        },

        close() { this.selectedUid = null; },

        reload() {
            this.dirty = false;
            window.location.reload();
        },

        markDirty() {
            this.dirty = true;
            this.status = '';
            this.statusKind = 'idle';
        },

        setStatus(text, kind) {
            this.status = text;
            this.statusKind = kind;
        },

        insertionIndex() {
            const index = this.blocks.findIndex((block) => block.uid === this.selectedUid);
            return index === -1 ? this.blocks.length : index + 1;
        },

        add(type, at = null) {
            const definition = this.types[type];
            if (!definition?.creatable) return;

            const block = this.newBlock(type);

            this.blocks.splice(at ?? this.insertionIndex(), 0, block);
            this.selectedUid = block.uid;
            this.markDirty();
        },

        move(index, delta) {
            const target = index + delta;
            if (target < 0 || target >= this.blocks.length) return;

            const [block] = this.blocks.splice(index, 1);
            this.blocks.splice(target, 0, block);
            this.markDirty();
        },

        remove(index) {
            const block = this.blocks[index];
            if (!block || block.locked) return;
            if (block.id && !window.confirm('Supprimer ce bloc ? La suppression sera appliquée à l\'enregistrement.')) return;

            if (block.id) this.pendingDeletions++;
            this.blocks.splice(index, 1);
            if (this.selectedUid === block.uid) this.selectedUid = null;
            this.markDirty();
        },

        dragStart(index, event) {
            this.dragIndex = index;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(index));
        },

        dragOver(index) {
            if (this.paletteType || this.dragIndex === null || this.dragIndex === index) return;

            const [block] = this.blocks.splice(this.dragIndex, 1);
            this.blocks.splice(index, 0, block);
            this.dragIndex = index;
            this.markDirty();
        },

        drop(index) {
            if (this.paletteType) {
                this.add(this.paletteType, index + 1);
                this.paletteType = null;
            }
            this.dragIndex = null;
        },

        paletteDrag(type, event) {
            this.paletteType = type;
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData('text/plain', type);
        },

        dropFromPalette() {
            if (!this.paletteType) return;
            this.add(this.paletteType, this.blocks.length);
            this.paletteType = null;
        },

        fieldError(key) {
            return this.errors[this.selectedUid]?.[key]?.[0] ?? '';
        },

        blockError(uid) {
            const errors = this.errors[uid];
            return errors ? (Object.values(errors)[0]?.[0] ?? '') : '';
        },

        async save() {
            if (this.saving) return;

            this.saving = true;
            this.errors = {};
            this.setStatus('Enregistrement…', 'info');
            const uids = this.blocks.map((block) => block.uid);
            const childUids = this.blocks.map((block) => (block.children ?? []).filter((child) => !child.locked).map((child) => child.uid));
            const contentUids = this.blocks.map((block) => (block.children ?? []).filter((child) => !child.locked)
                .map((child) => (child.children ?? []).filter((content) => !content.locked).map((content) => content.uid)));

            try {
                const response = await fetch(this.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify(this.requestBody()),
                });
                const body = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    this.errors = mapErrors(body.errors ?? {}, uids, childUids, contentUids);
                    const first = Object.keys(this.errors).find((key) => key !== '_global');
                    if (first) this.selectedUid = first;
                    this.setStatus(this.errors._global?.[0] ?? 'Certains blocs sont invalides. Rien n\'a été enregistré.', 'error');
                } else if (response.status === 409) {
                    this.stale = true;
                    this.setStatus('Cette page a \u00e9t\u00e9 modifi\u00e9e ailleurs. Rien n\u2019a \u00e9t\u00e9 enregistr\u00e9 : rechargez pour obtenir la derni\u00e8re version.', 'error');
                } else if (response.status === 419) {
                    this.setStatus('Session expirée : rechargez la page (vos modifications ne sont pas enregistrées).', 'error');
                } else if (response.status === 403) {
                    this.setStatus('Accès refusé.', 'error');
                } else if (!response.ok) {
                    this.setStatus(`Erreur ${response.status} : rien n'a été enregistré.`, 'error');
                } else {
                    this.version = body.version ?? this.version;
                    this.stale = false;
                    this.pendingDeletions = 0;
                    this.deleteCode = '';
                    this.requiresDeleteCode = body.requiresDeleteCode ?? this.requiresDeleteCode;
                    this.applySaved(body.blocks ?? []);
                }
            } catch {
                this.setStatus('Échec réseau : rien n\'a été enregistré.', 'error');
            } finally {
                this.saving = false;
            }
        },

        /** Corps du POST : le code n'est envoye que si une suppression est en attente. */
        requestBody() {
            const body = { blocks: buildPayload(this.blocks), version: this.version };
            if (this.requiresDeleteCode && this.pendingDeletions > 0) body.delete_code = this.deleteCode;
            return body;
        },

        /** Relie les ids serveur par position ; recharge si la page a divergé (autre onglet). */
        applySaved(saved) {
            const aligned = saved.length === this.blocks.length
                && saved.every((item, index) => item.type === this.blocks[index].type && this.childrenAligned(item, this.blocks[index]));

            this.dirty = false;

            if (!aligned) {
                window.location.reload();
                return;
            }

            saved.forEach((item, index) => {
                const block = this.blocks[index];
                block.id = item.id;
                block.mediaId = null;
                this.linkChildren(item, block);
            });
            this.setStatus('Enregistré.', 'ok');
        },

        /** Enfants editables d'un conteneur, par colonne, dans l'ordre d'envoi (celui des ids serveur). */
        sentChildren(block, slot) {
            return (block.children ?? []).filter((child) => !child.locked && child.slotIndex === slot);
        },

        childrenAligned(item, block) {
            if (!Array.isArray(block.children)) return true;

            const slots = new Set([...block.children.map((child) => child.slotIndex), ...(item.children ?? []).map((child) => child.slot_index)]);

            const sameCounts = [...slots].every((slot) => this.sentChildren(block, slot).length === (item.children ?? []).filter((child) => child.slot_index === slot).length);

            return sameCounts && this.contentsAligned(item, block);
        },

        /** Contenus des items d'un accordeon : meme nombre envoye et renvoye, item par item. */
        contentsAligned(item, block) {
            return block.children.every((child) => {
                if (child.type !== ITEM_TYPE || child.locked) return true;

                const server = (item.children ?? []).find((node) => node.slot_index === child.slotIndex);

                return this.itemContents(child).length === (server?.children ?? []).length;
            });
        },

        /** Relie par position les ids des contenus d'un item enregistre. */
        linkContents(serverItem, item) {
            if (item.type !== ITEM_TYPE) return;

            this.itemContents(item).forEach((content, position) => { content.id = serverItem.children[position].id; });
        },

        linkChildren(item, block) {
            if (!Array.isArray(block.children)) return;

            for (const child of block.children) {
                child.mediaId = null;
                for (const content of child.children ?? []) content.mediaId = null;
            }

            const slots = new Set((item.children ?? []).map((child) => child.slot_index));
            for (const slot of slots) {
                const server = item.children.filter((child) => child.slot_index === slot);
                this.sentChildren(block, slot).forEach((child, position) => {
                    child.id = server[position].id;
                    this.linkContents(server[position], child);
                });
            }
        },
    };
}

if (typeof document !== 'undefined') {
    const mount = document.querySelector('[data-page-builder]');
    const template = document.getElementById('page-builder-template');

    if (mount && template && window.Alpine) {
        // Alpine est deja demarre (app.js) : on enregistre le composant, puis on
        // insere le markup, que Alpine initialise a l'ajout au DOM.
        window.Alpine.data('pageBuilder', pageBuilder);
        mount.replaceChildren(template.content.cloneNode(true));
    }
}
