/**
 * Page Builder (admin) : logique uniquement.
 * Les classes Tailwind vivent dans la vue Blade : le scan Tailwind ne lit pas resources/js.
 */

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const clone = (value) => JSON.parse(JSON.stringify(value));

/** Meme limite que le serveur (BlockSyncService::MAX_GALLERY_ITEMS). */
export const MAX_GALLERY_ITEMS = 20;

/** Blocs verrouilles : id et type seulement. Nouveaux blocs : sans id. */
export function buildPayload(blocks) {
    return blocks.map((block) => (block.locked
        ? { id: block.id, type: block.type }
        : {
            id: block.id ?? undefined,
            type: block.type,
            data: block.data,
            media_id: block.mediaId ?? undefined,
            media_items: block.mediaItems?.map(({ id, alt, caption }) => ({ id, alt: alt || null, caption: caption || null })),
        }));
}

/**
 * Convertit les erreurs Laravel (`blocks.N.data.champ`, `blocks.N.id`...)
 * en { uid: { champ: [messages] }, _global: [messages] }.
 */
export function mapErrors(errors, uids) {
    const out = {};

    for (const [key, messages] of Object.entries(errors)) {
        const match = key.match(/^blocks\.(\d+)\.(?:data\.)?(.+)$/);
        const uid = match ? uids[Number(match[1])] : null;

        if (!uid) {
            (out._global ??= []).push(...messages);
            continue;
        }

        ((out[uid] ??= {})[match[2]] ??= []).push(...messages);
    }

    return out;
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
        version: null,
        stale: false,
        requiresDeleteCode: false,
        deleteCode: '',
        pendingDeletions: 0,

        init() {
            const config = JSON.parse(this.$root.dataset.config);
            this.types = config.types;
            this.saveUrl = config.saveUrl;
            this.version = config.version ?? null;
            this.requiresDeleteCode = config.requiresDeleteCode ?? false;
            this.blocks = config.blocks.map((raw) => this.hydrate(raw));

            window.addEventListener('beforeunload', (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });
        },

        hydrate(raw) {
            return {
                uid: `b${raw.id}`,
                id: raw.id,
                type: raw.type,
                label: raw.label,
                locked: raw.locked,
                editUrl: raw.editUrl ?? null,
                childrenCount: raw.childrenCount ?? 0,
                media: raw.media ?? null,
                mediaId: null,
                mediaItems: raw.mediaItems ?? null,
                data: raw.locked ? {} : { ...clone(this.types[raw.type]?.defaults ?? {}), ...(raw.data ?? {}) },
            };
        },

        get palette() {
            return Object.entries(this.types)
                .filter(([, definition]) => definition.creatable)
                .map(([type, definition]) => ({ type, label: definition.label }));
        },

        get current() {
            return this.blocks.find((block) => block.uid === this.selectedUid) ?? null;
        },

        get fields() {
            return this.current && !this.current.locked ? (this.types[this.current.type]?.fields ?? []) : [];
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
                case 'bouton': return clip(data.label);
                case 'citation': return clip(data.content);
                case 'separateur': return data.style === 'epais' ? 'Trait épais' : 'Trait fin';
                default: return '';
            }
        },

        select(uid) { this.selectedUid = uid; },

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

            const block = {
                uid: `n${++this.seq}`,
                id: null,
                type,
                label: definition.label,
                locked: false,
                editUrl: null,
                childrenCount: 0,
                media: null,
                mediaId: null,
                mediaItems: definition.mediaMultiple ? [] : null,
                data: clone(definition.defaults),
            };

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
                    this.errors = mapErrors(body.errors ?? {}, uids);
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
                && saved.every((item, index) => item.type === this.blocks[index].type);

            this.dirty = false;

            if (!aligned) {
                window.location.reload();
                return;
            }

            saved.forEach((item, index) => { this.blocks[index].id = item.id; this.blocks[index].mediaId = null; });
            this.setStatus('Enregistré.', 'ok');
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
