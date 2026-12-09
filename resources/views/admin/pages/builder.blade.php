<x-admin.layout title="Page Builder">
    @vite(['resources/js/admin/page-builder.js'])

    <div class="mb-4">
        <a href="{{ route('admin.pages.edit', $page) }}" class="text-sm text-cidst-muted hover:underline">&larr; Retour à la page</a>
        <h1 class="mt-1 font-display text-2xl font-bold text-cidst-text">Page Builder</h1>
        <p class="text-sm text-cidst-muted">{{ $page->title }}</p>
    </div>

    <div data-page-builder></div>

    <noscript>
        <p class="rounded-lg border border-cidst-border bg-cidst-surface p-4 text-sm">
            Le Page Builder nécessite JavaScript.
            <a href="{{ $builder['classicUrl'] }}" class="font-medium text-cidst-primary underline">Utiliser l'éditeur classique</a>
        </p>
    </noscript>

    <x-admin.media-picker />

    <template id="page-builder-template">
        <div x-data="pageBuilder" data-config="{{ json_encode($builder) }}"
             x-on:keydown.window.ctrl.s.prevent="save()" x-on:keydown.window.meta.s.prevent="save()">

            {{-- Barre d'actions --}}
            <div class="sticky top-16 z-30 mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-cidst-border bg-cidst-surface/95 p-3 shadow-sm backdrop-blur">
                <a href="{{ $builder['classicUrl'] }}" class="rounded-lg border border-cidst-border px-3 py-2 text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary">Éditeur classique</a>
                <p role="status" aria-live="polite" class="min-w-0 flex-1 text-sm"
                   x-bind:class="statusKind === 'ok' ? 'text-cidst-success' : (statusKind === 'error' ? 'text-cidst-danger' : 'text-cidst-muted')"
                   x-text="status || (dirty ? 'Modifications non enregistrées' : '')"></p>
                <label x-show="requiresDeleteCode && pendingDeletions > 0" x-cloak class="flex items-center gap-2 text-sm text-cidst-text">
                    <span>Code de suppression</span>
                    <input type="password" autocomplete="off" x-model="deleteCode" class="w-36 rounded-lg border border-cidst-border px-2 py-1.5 text-sm focus:border-cidst-primary focus:outline-none focus:ring-2 focus:ring-cidst-primary/40">
                </label>
                <button type="button" x-show="stale" x-cloak x-on:click="reload()" class="rounded-lg border border-cidst-primary px-3 py-2 text-sm font-medium text-cidst-primary hover:bg-cidst-primary hover:text-white focus:outline-none focus:ring-2 focus:ring-cidst-primary/40">Recharger</button>
                <button type="button"
                        class="rounded-lg bg-cidst-primary px-4 py-2 text-sm font-semibold text-white hover:bg-cidst-primary/90 focus:outline-none focus:ring-2 focus:ring-cidst-primary/40 disabled:cursor-not-allowed disabled:opacity-50"
                        x-bind:disabled="saving || !dirty" x-on:click="save()">
                    <span x-text="saving ? 'Enregistrement…' : 'Enregistrer'"></span>
                </button>
            </div>

            <div class="grid items-start gap-4 lg:grid-cols-[13rem_minmax(0,1fr)_21rem]">

                {{-- Palette --}}
                <aside aria-label="Blocs disponibles" class="rounded-xl border border-cidst-border bg-cidst-surface p-3 lg:sticky lg:top-36">
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-cidst-muted">Ajouter un bloc</h2>
                    <div class="flex gap-2 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible lg:pb-0">
                        <template x-for="item in palette" x-bind:key="item.type">
                            <button type="button" draggable="true"
                                    class="shrink-0 rounded-lg border border-cidst-border bg-cidst-bg px-3 py-2 text-left text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary focus:outline-none focus:ring-2 focus:ring-cidst-primary/40"
                                    x-on:click="add(item.type)"
                                    x-on:dragstart="paletteDrag(item.type, $event)"
                                    x-on:dragend="paletteType = null"
                                    x-text="'+ ' + item.label"></button>
                        </template>
                    </div>
                </aside>

                {{-- Canevas --}}
                <section aria-label="Contenu de la page" class="min-h-48 space-y-2 pb-24 lg:pb-0"
                         x-on:dragover.prevent x-on:drop.prevent="dropFromPalette()">
                    <template x-if="blocks.length === 0">
                        <p class="rounded-xl border-2 border-dashed border-cidst-border bg-cidst-surface p-8 text-center text-sm text-cidst-muted">
                            Cette page est vide. Cliquez sur un bloc de la palette, ou glissez-le ici.
                        </p>
                    </template>

                    <template x-for="(block, index) in blocks" x-bind:key="block.uid">
                        <div role="button" tabindex="0" draggable="true"
                             class="flex items-start gap-3 rounded-xl border p-3 shadow-sm transition focus:outline-none focus:ring-2 focus:ring-cidst-primary/40"
                             x-bind:class="(selectedUid === block.uid ? 'border-cidst-primary ring-2 ring-cidst-primary/30' : 'border-cidst-border') + ' ' + (block.locked ? 'bg-cidst-bg' : 'bg-cidst-surface') + ' ' + (dragIndex === index ? 'opacity-50' : 'cursor-grab')"
                             x-bind:aria-pressed="selectedUid === block.uid"
                             x-on:click="select(block.uid)"
                             x-on:keydown.enter.self.prevent="select(block.uid)"
                             x-on:keydown.space.self.prevent="select(block.uid)"
                             x-on:dragstart="dragStart(index, $event)"
                             x-on:dragover.prevent="dragOver(index)"
                             x-on:drop.prevent.stop="drop(index)"
                             x-on:dragend="dragIndex = null">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-cidst-text" x-text="block.label"></span>
                                    <span x-show="block.locked" class="rounded bg-cidst-secondary/10 px-2 py-0.5 text-xs text-cidst-muted">Verrouillé</span>
                                    <span x-show="block.id === null" class="rounded bg-cidst-primary/10 px-2 py-0.5 text-xs text-cidst-primary">Nouveau</span>
                                </div>
                                <p class="mt-1 truncate text-sm text-cidst-muted" x-text="summary(block)"></p>
                                <p x-show="containerError(block)" class="mt-1 text-xs font-medium text-cidst-danger" x-text="containerError(block)"></p>

                                {{-- Conteneur (colonnes) : une zone par colonne, avec ses blocs --}}
                                <template x-if="isContainer(block)">
                                    <div class="mt-3 space-y-2">
                                        <template x-for="slot in columnSlots(block)" x-bind:key="block.uid + ':col:' + slot">
                                            <div class="rounded-lg border border-dashed border-cidst-border bg-cidst-bg p-2">
                                                <p class="text-xs font-semibold text-cidst-muted" x-text="'Colonne ' + (slot + 1)"></p>
                                                <ul class="mt-1 space-y-1">
                                                    <template x-for="(child, childIndex) in slotChildren(block, slot)" x-bind:key="child.uid">
                                                        <li class="flex items-center gap-1 rounded-md border bg-cidst-surface px-2 py-1.5 text-sm"
                                                            x-bind:class="selectedUid === child.uid ? 'border-cidst-primary ring-1 ring-cidst-primary/30' : 'border-cidst-border'">
                                                            <button type="button" class="min-w-0 flex-1 text-left focus:outline-none focus:ring-2 focus:ring-cidst-primary/40" x-on:click.stop="select(child.uid)">
                                                                <span class="font-medium text-cidst-text" x-text="child.label"></span>
                                                                <span x-show="child.id === null" class="ml-1 text-xs text-cidst-primary">Nouveau</span>
                                                                <span class="block truncate text-xs text-cidst-muted" x-text="summary(child)"></span>
                                                                <span x-show="blockError(child.uid)" class="block text-xs font-medium text-cidst-danger" x-text="blockError(child.uid)"></span>
                                                            </button>
                                                            <button type="button" class="rounded p-1 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                                                    aria-label="Monter le bloc dans la colonne" x-bind:disabled="childIndex === 0" x-on:click.stop="moveChild(block, child, -1)">&uarr;</button>
                                                            <button type="button" class="rounded p-1 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                                                    aria-label="Descendre le bloc dans la colonne" x-bind:disabled="childIndex === slotChildren(block, slot).length - 1" x-on:click.stop="moveChild(block, child, 1)">&darr;</button>
                                                            <button type="button" class="rounded p-1 text-cidst-danger hover:bg-cidst-danger-soft"
                                                                    aria-label="Retirer le bloc de la colonne" x-on:click.stop="removeChild(block, child)">&times;</button>
                                                        </li>
                                                    </template>
                                                </ul>
                                                <select class="mt-2 w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary"
                                                        aria-label="Ajouter un bloc dans la colonne"
                                                        x-on:click.stop x-on:change.stop="addChild(block, slot, $event.target.value); $event.target.value = ''">
                                                    <option value="">+ Ajouter un bloc…</option>
                                                    <template x-for="item in nestablePalette" x-bind:key="item.type">
                                                        <option x-bind:value="item.type" x-text="item.label"></option>
                                                    </template>
                                                </select>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                {{-- Accordéon : titres et ordre des items (le contenu d'un item se gère dans l'inspecteur) --}}
                                <template x-if="isAccordion(block)">
                                    <div class="mt-3 rounded-lg border border-dashed border-cidst-border bg-cidst-bg p-2">
                                        <p class="text-xs font-semibold text-cidst-muted" x-text="'Items (' + block.children.length + ' / ' + maxItems + ')'"></p>
                                        <ul class="mt-1 space-y-1">
                                            <template x-for="(item, itemIndex) in block.children" x-bind:key="item.uid">
                                                <li class="flex items-center gap-1 rounded-md border bg-cidst-surface px-2 py-1.5 text-sm"
                                                    x-bind:class="selectedUid === item.uid ? 'border-cidst-primary ring-1 ring-cidst-primary/30' : 'border-cidst-border'">
                                                    <button type="button" class="min-w-0 flex-1 text-left focus:outline-none focus:ring-2 focus:ring-cidst-primary/40" x-on:click.stop="select(item.uid)">
                                                        <span class="font-medium text-cidst-text" x-text="item.data.title || 'Item sans titre'"></span>
                                                        <span x-show="item.id === null" class="ml-1 text-xs text-cidst-primary">Nouveau</span>
                                                        <span class="block truncate text-xs text-cidst-muted" x-text="(item.children?.length ?? 0) + ' bloc(s) de contenu'"></span>
                                                        <span x-show="blockError(item.uid)" class="block text-xs font-medium text-cidst-danger" x-text="blockError(item.uid)"></span>
                                                    </button>
                                                    <button type="button" class="rounded p-1 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                                            aria-label="Monter cet item" x-bind:disabled="itemIndex === 0" x-on:click.stop="moveItem(block, item, -1)">&uarr;</button>
                                                    <button type="button" class="rounded p-1 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                                            aria-label="Descendre cet item" x-bind:disabled="itemIndex === block.children.length - 1" x-on:click.stop="moveItem(block, item, 1)">&darr;</button>
                                                    <button type="button" class="rounded p-1 text-cidst-danger hover:bg-cidst-danger-soft"
                                                            aria-label="Supprimer cet item" x-on:click.stop="removeItem(block, item)">&times;</button>
                                                </li>
                                            </template>
                                        </ul>
                                        <button type="button" class="mt-2 w-full rounded-lg border border-cidst-border px-3 py-2 text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary disabled:opacity-40"
                                                x-bind:disabled="block.children.length >= maxItems" x-on:click.stop="addItem(block)">+ Ajouter un item</button>
                                    </div>
                                </template>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <button type="button" class="rounded p-1.5 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                        aria-label="Monter le bloc" x-bind:disabled="index === 0" x-on:click.stop="move(index, -1)">&uarr;</button>
                                <button type="button" class="rounded p-1.5 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                        aria-label="Descendre le bloc" x-bind:disabled="index === blocks.length - 1" x-on:click.stop="move(index, 1)">&darr;</button>
                                <button type="button" x-show="!block.locked" class="rounded p-1.5 text-cidst-danger hover:bg-cidst-danger-soft"
                                        aria-label="Supprimer le bloc" x-on:click.stop="remove(index)">&times;</button>
                            </div>
                        </div>
                    </template>
                </section>

                {{-- Inspecteur : colonne à droite sur grand écran, tiroir en bas sur mobile --}}
                <aside aria-label="Propriétés du bloc"
                       class="fixed inset-x-0 bottom-0 z-40 max-h-[75vh] overflow-y-auto rounded-t-2xl border border-cidst-border bg-cidst-surface p-4 shadow-2xl lg:sticky lg:top-36 lg:z-auto lg:max-h-[calc(100vh-10rem)] lg:rounded-xl lg:shadow-sm"
                       x-bind:class="current ? '' : 'hidden lg:block'">

                    <p x-show="!current" class="text-sm text-cidst-muted">Sélectionnez un bloc pour modifier ses propriétés.</p>

                    <template x-if="current">
                        <div class="space-y-4" x-on:input="markDirty()" x-on:change="markDirty()">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="font-display text-lg font-semibold text-cidst-text" x-text="current.label"></h2>
                                <button type="button" class="rounded p-1.5 text-cidst-muted hover:bg-cidst-bg lg:hidden" aria-label="Fermer" x-on:click="close()">&times;</button>
                            </div>

                            {{-- Bloc range dans une colonne : retour au conteneur et choix de la colonne --}}
                            {{-- Item d'accordéon : retour à l'accordéon et accès au contenu --}}
                            <template x-if="currentIsItem">
                                <div class="space-y-2">
                                    <button type="button" class="text-sm text-cidst-muted hover:underline" x-on:click="select(current.parentUid)">&larr; Retour à l'accordéon</button>
                                    <p class="rounded-lg bg-cidst-bg p-2 text-xs text-cidst-muted" x-text="itemContentHint"></p>

                                    {{-- Contenu de l'item : le sous-formulaire arrête input/change (sinon la page serait marquée modifiée à chaque saisie) --}}
                                    <fieldset id="item-content" class="space-y-2 rounded-lg border border-cidst-border p-2" x-on:input.stop x-on:change.stop>
                                        <legend class="px-1 text-xs font-semibold text-cidst-muted" x-text="'Contenu (' + itemContents(current).length + ' / ' + maxItemContents + ')'"></legend>
                                        <ul class="space-y-1">
                                            <template x-for="(content, contentIndex) in itemContents(current)" x-bind:key="content.uid">
                                                <li class="flex items-center gap-1 rounded-md border bg-cidst-surface px-2 py-1.5 text-sm"
                                                    x-bind:class="selectedUid === content.uid ? 'border-cidst-primary ring-1 ring-cidst-primary/30' : 'border-cidst-border'">
                                                    <button type="button" class="min-w-0 flex-1 text-left focus:outline-none focus:ring-2 focus:ring-cidst-primary/40" x-on:click.stop="select(content.uid)">
                                                        <span class="font-medium text-cidst-text" x-text="content.label"></span>
                                                        <span x-show="content.id === null" class="ml-1 text-xs text-cidst-primary">Nouveau</span>
                                                        <span class="block truncate text-xs text-cidst-muted" x-text="summary(content)"></span>
                                                        <span x-show="blockError(content.uid)" class="block text-xs font-medium text-cidst-danger" x-text="blockError(content.uid)"></span>
                                                    </button>
                                                    <button type="button" class="rounded p-1 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                                            aria-label="Monter le bloc dans l'item" x-bind:disabled="contentIndex === 0" x-on:click.stop="moveItemContent(current, content, -1)">&uarr;</button>
                                                    <button type="button" class="rounded p-1 text-cidst-muted hover:bg-cidst-bg hover:text-cidst-text disabled:opacity-30"
                                                            aria-label="Descendre le bloc dans l'item" x-bind:disabled="contentIndex === itemContents(current).length - 1" x-on:click.stop="moveItemContent(current, content, 1)">&darr;</button>
                                                    <button type="button" class="rounded p-1 text-cidst-danger hover:bg-cidst-danger-soft"
                                                            aria-label="Retirer le bloc de l'item" x-on:click.stop="removeItemContent(current, content)">&times;</button>
                                                </li>
                                            </template>
                                        </ul>
                                        <p x-show="itemContents(current).length === 0" class="text-xs text-cidst-muted">Aucun bloc dans cet item.</p>
                                        <select class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary disabled:opacity-40"
                                                aria-label="Ajouter un bloc dans l'item" x-bind:disabled="itemContents(current).length >= maxItemContents"
                                                x-on:change.stop="addItemContent(current, $event.target.value); $event.target.value = ''">
                                            <option value="">+ Ajouter un bloc…</option>
                                            <template x-for="entry in nestablePalette" x-bind:key="entry.type">
                                                <option x-bind:value="entry.type" x-text="entry.label"></option>
                                            </template>
                                        </select>
                                    </fieldset>

                                    <a x-show="current.id && current.editUrl" x-bind:href="current.editUrl"
                                       class="inline-block rounded-lg border border-cidst-border px-3 py-2 text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary">Ouvrir l'item dans l'éditeur classique</a>
                                </div>
                            </template>

                            {{-- Bloc de contenu d'un item : retour à l'item (pas de choix de colonne) --}}
                            <template x-if="currentIsItemContent">
                                <button type="button" class="text-sm text-cidst-muted hover:underline" x-on:click="select(current.parentUid)">&larr; Retour à l'item</button>
                            </template>

                            <template x-if="currentIsColumnChild">
                                <div class="space-y-2">
                                    <button type="button" class="text-sm text-cidst-muted hover:underline" x-on:click="select(current.parentUid)">&larr; Retour aux colonnes</button>
                                    <div class="space-y-1">
                                        <label class="block text-sm font-medium text-cidst-text" for="child-slot">Colonne</label>
                                        <select id="child-slot" x-model.number="current.slotIndex"
                                                class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary">
                                            <template x-for="slot in siblingSlots" x-bind:key="slot">
                                                <option x-bind:value="slot" x-text="'Colonne ' + (slot + 1)"></option>
                                            </template>
                                        </select>
                                    </div>
                                </div>
                            </template>

                            <template x-if="current.locked">
                                <div class="space-y-3 text-sm text-cidst-muted">
                                    <p>Ce bloc est géré par l'éditeur classique. Le Page Builder le conserve tel quel, avec son contenu imbriqué : vous pouvez seulement le déplacer.</p>
                                    <a x-bind:href="current.editUrl" class="inline-block rounded-lg border border-cidst-border px-3 py-2 font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary">Modifier dans l'éditeur classique</a>
                                </div>
                            </template>

                            <p x-show="!current.locked && types[current.type]?.note" class="rounded-lg bg-cidst-bg p-2 text-xs text-cidst-muted" x-text="types[current.type]?.note"></p>

                            <template x-if="showsMedia">
                                <div class="space-y-2">
                                    <span class="block text-sm font-medium text-cidst-text"><span x-text="mediaKind === 'video' ? 'Vidéo' : 'Image'"></span> <span class="text-cidst-primary">*</span></span>
                                    <template x-if="current.media && current.media.url">
                                        <img x-bind:src="current.media.url" x-bind:alt="current.media.name"
                                             class="h-32 w-full rounded-lg border border-cidst-border object-cover">
                                    </template>
                                    <p x-show="current.media && !current.media.url" class="rounded-lg border border-cidst-border bg-cidst-bg p-4 text-center text-sm text-cidst-text" x-text="current.media?.name"></p>
                                    <p x-show="!current.media" class="rounded-lg border-2 border-dashed border-cidst-border p-4 text-center text-sm text-cidst-muted" x-text="mediaKind === 'video' ? 'Aucune vidéo choisie.' : 'Aucune image choisie.'"></p>
                                    <button type="button"
                                            class="rounded-lg border border-cidst-border px-3 py-2 text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary focus:outline-none focus:ring-2 focus:ring-cidst-primary/40"
                                            x-on:click="pickMedia()" x-text="current.media ? 'Changer' : (mediaKind === 'video' ? 'Choisir une vidéo' : 'Choisir une image')"></button>
                                    <p x-show="fieldError('media_id')" class="text-xs font-medium text-cidst-danger" x-text="fieldError('media_id')"></p>
                                </div>
                            </template>

                            {{-- Galerie : liste ordonnee d'images avec alt et legende par image --}}
                            <template x-if="showsGallery">
                                <div class="space-y-2">
                                    <span class="block text-sm font-medium text-cidst-text">Images <span class="text-cidst-primary">*</span>
                                        <span class="text-xs font-normal text-cidst-muted" x-text="'(' + current.mediaItems.length + ' / {{ \App\Services\PageBuilder\BlockSyncService::MAX_GALLERY_ITEMS }})'"></span>
                                    </span>
                                    <p x-show="current.mediaItems.length === 0" class="rounded-lg border-2 border-dashed border-cidst-border p-4 text-center text-sm text-cidst-muted">Aucune image choisie.</p>
                                    <ul class="space-y-2">
                                        <template x-for="(item, itemIndex) in current.mediaItems" x-bind:key="item.id">
                                            <li class="space-y-2 rounded-lg border border-cidst-border bg-cidst-bg p-2">
                                                <div class="flex items-center gap-2">
                                                    <img x-bind:src="item.url" alt="" class="h-12 w-12 shrink-0 rounded object-cover">
                                                    <span class="min-w-0 flex-1 truncate text-xs text-cidst-muted" x-text="item.name"></span>
                                                    <button type="button" class="rounded p-1.5 text-cidst-muted hover:bg-cidst-surface hover:text-cidst-text disabled:opacity-30"
                                                            aria-label="Monter l'image" x-bind:disabled="itemIndex === 0" x-on:click="moveGalleryItem(itemIndex, -1)">&uarr;</button>
                                                    <button type="button" class="rounded p-1.5 text-cidst-muted hover:bg-cidst-surface hover:text-cidst-text disabled:opacity-30"
                                                            aria-label="Descendre l'image" x-bind:disabled="itemIndex === current.mediaItems.length - 1" x-on:click="moveGalleryItem(itemIndex, 1)">&darr;</button>
                                                    <button type="button" class="rounded p-1.5 text-cidst-danger hover:bg-cidst-danger-soft"
                                                            aria-label="Retirer l'image" x-on:click="removeGalleryItem(itemIndex)">&times;</button>
                                                </div>
                                                <input type="text" maxlength="255" x-model="item.alt" placeholder="Texte alternatif" aria-label="Texte alternatif de l'image"
                                                       class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary">
                                                <input type="text" maxlength="255" x-model="item.caption" placeholder="Légende" aria-label="Légende de l'image"
                                                       class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary">
                                            </li>
                                        </template>
                                    </ul>
                                    <button type="button"
                                            class="rounded-lg border border-cidst-border px-3 py-2 text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary focus:outline-none focus:ring-2 focus:ring-cidst-primary/40 disabled:cursor-not-allowed disabled:opacity-50"
                                            x-bind:disabled="current.mediaItems.length >= {{ \App\Services\PageBuilder\BlockSyncService::MAX_GALLERY_ITEMS }}"
                                            x-on:click="pickGallery()">Ajouter des images</button>
                                    <p x-show="mediaItemsError()" class="text-xs font-medium text-cidst-danger" x-text="mediaItemsError()"></p>
                                </div>
                            </template>

                            <template x-for="field in fields" x-bind:key="current.uid + ':' + field.key">
                                <div class="space-y-1" x-show="fieldVisible(field)">
                                    <label x-show="field.type !== 'checkbox'" class="block text-sm font-medium text-cidst-text" x-bind:for="'field-' + field.key">
                                        <span x-text="field.label"></span><span x-show="field.required" class="text-cidst-primary"> *</span>
                                    </label>

                                    <template x-if="field.type === 'text'">
                                        <input type="text" x-bind:id="'field-' + field.key" x-bind:maxlength="field.max" x-model="current.data[field.key]"
                                               class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary"
                                               x-bind:class="fieldError(field.key) ? 'border-cidst-danger' : ''">
                                    </template>

                                    <template x-if="field.type === 'textarea'">
                                        <textarea rows="7" x-bind:id="'field-' + field.key" x-model="current.data[field.key]"
                                                  class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary"
                                                  x-bind:class="fieldError(field.key) ? 'border-cidst-danger' : ''"></textarea>
                                    </template>

                                    <template x-if="field.type === 'number'">
                                        <input type="number" x-bind:id="'field-' + field.key" x-bind:min="field.min" x-bind:max="field.max" x-model.number="current.data[field.key]"
                                               class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary"
                                               x-bind:class="fieldError(field.key) ? 'border-cidst-danger' : ''">
                                    </template>

                                    <template x-if="field.type === 'select'">
                                        <select x-bind:id="'field-' + field.key" x-model="current.data[field.key]"
                                                class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary">
                                            <template x-for="option in field.options" x-bind:key="option.value">
                                                <option x-bind:value="option.value" x-bind:selected="String(option.value) === String(current.data[field.key] ?? '')" x-text="option.label"></option>
                                            </template>
                                        </select>
                                    </template>

                                    <template x-if="field.type === 'checkbox'">
                                        <label class="flex items-center gap-2 text-sm text-cidst-text">
                                            <input type="checkbox" x-model="current.data[field.key]" class="rounded border-cidst-border text-cidst-primary focus:ring-cidst-primary">
                                            <span x-text="field.label"></span>
                                        </label>
                                    </template>

                                    <p x-show="field.help" class="text-xs text-cidst-muted" x-text="field.help"></p>
                                    <p x-show="fieldError(field.key)" class="text-xs font-medium text-cidst-danger" x-text="fieldError(field.key)"></p>
                                </div>
                            </template>

                            {{-- Envoi d'un nouveau PDF : requête séparée de l'enregistrement (route admin.pages.builder.pdf.store).
                                 Les événements input/change s'arrêtent ici : remplir ce formulaire ne modifie pas la page. --}}
                            <template x-if="showsPdfUpload">
                                <fieldset id="pdf-upload" x-on:input.stop x-on:change.stop x-bind:disabled="pdfUpload.busy"
                                          class="space-y-3 rounded-lg border border-cidst-border p-3">
                                    <legend class="px-1 text-xs font-semibold uppercase tracking-wide text-cidst-muted">Envoyer un nouveau PDF</legend>

                                    <div class="space-y-1">
                                        <label for="pdf-upload-files" class="block text-sm font-medium text-cidst-text">Fichiers PDF</label>
                                        <input id="pdf-upload-files" type="file" accept="application/pdf,.pdf" multiple aria-describedby="pdf-upload-help"
                                               class="block w-full text-sm text-cidst-text file:mr-3 file:cursor-pointer file:rounded-lg file:border file:border-cidst-border file:bg-cidst-bg file:px-3 file:py-2 file:text-sm file:font-medium file:text-cidst-text hover:file:border-cidst-primary"
                                               x-on:change="setPdfFiles($event.target.files); $event.target.value = ''">
                                        <p id="pdf-upload-help" class="text-xs text-cidst-muted">{{ config('media.max_pdfs', 10) }} fichiers au plus, {{ round(config('media.max_pdf_upload_kb') / 1024) }} Mo chacun.</p>
                                    </div>

                                    <ul class="space-y-1" x-show="pdfUpload.files.length > 0" aria-label="Fichiers choisis">
                                        <template x-for="(file, fileIndex) in pdfUpload.files" x-bind:key="fileIndex + ':' + file.name">
                                            <li class="flex items-center gap-2 rounded-lg bg-cidst-bg px-2 py-1 text-xs text-cidst-text">
                                                <span class="min-w-0 flex-1 truncate" x-text="file.name"></span>
                                                <button type="button" class="rounded p-1.5 text-cidst-danger hover:bg-cidst-danger-soft focus:outline-none focus:ring-2 focus:ring-cidst-primary/40"
                                                        x-bind:aria-label="'Retirer ' + file.name" x-on:click="removePdfFile(fileIndex)">&times;</button>
                                            </li>
                                        </template>
                                    </ul>

                                    <div class="space-y-1">
                                        <label for="pdf-upload-title" class="block text-sm font-medium text-cidst-text">Titre du document <span class="text-cidst-primary">*</span></label>
                                        <input id="pdf-upload-title" type="text" maxlength="255" x-model="pdfUpload.title"
                                               x-bind:aria-invalid="pdfUpload.errors.title ? 'true' : 'false'"
                                               class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary"
                                               x-bind:class="pdfUpload.errors.title ? 'border-cidst-danger' : ''">
                                    </div>

                                    <label class="flex items-center gap-2 text-sm text-cidst-text">
                                        <input type="checkbox" x-model="pdfUpload.watermark" class="rounded border-cidst-border text-cidst-primary focus:ring-cidst-primary">
                                        <span>Appliquer le filigrane</span>
                                    </label>

                                    <div id="pdf-upload-errors" role="alert" x-show="Object.keys(pdfUpload.errors).length > 0" class="space-y-1">
                                        <template x-for="(message, messageIndex) in Object.values(pdfUpload.errors).flat()" x-bind:key="messageIndex + ':' + message">
                                            <p class="text-xs font-medium text-cidst-danger" x-text="message"></p>
                                        </template>
                                    </div>

                                    <button type="button"
                                            class="rounded-lg border border-cidst-border px-3 py-2 text-sm font-medium text-cidst-text hover:border-cidst-primary hover:text-cidst-primary focus:outline-none focus:ring-2 focus:ring-cidst-primary/40 disabled:cursor-not-allowed disabled:opacity-50"
                                            x-bind:disabled="pdfUpload.busy" x-on:click="uploadPdf()"
                                            x-text="pdfUpload.busy ? 'Envoi en cours…' : 'Envoyer le PDF'"></button>

                                    <p class="text-xs text-cidst-muted">Le document est créé dès l'envoi ; il n'est lié au bloc qu'à l'enregistrement de la page. Un document envoyé mais non lié reste disponible dans « Documents PDF ».</p>
                                </fieldset>
                            </template>

                            {{-- Apparence : options stockees dans data.design (jamais data.style) --}}
                            <template x-if="designFields.length > 0">
                                <fieldset class="space-y-3 rounded-lg border border-cidst-border p-3">
                                    <legend class="px-1 text-xs font-semibold uppercase tracking-wide text-cidst-muted">Apparence</legend>

                                    <template x-for="field in designFields" x-bind:key="current.uid + ':design:' + field.key">
                                        <div class="space-y-1">
                                            <label class="block text-sm font-medium text-cidst-text" x-bind:for="'design-' + field.key" x-text="field.label"></label>

                                            <select x-bind:id="'design-' + field.key"
                                                    class="w-full rounded-lg border-cidst-border text-sm focus:border-cidst-primary focus:ring-cidst-primary"
                                                    x-bind:class="fieldError('design.' + field.key) ? 'border-cidst-danger' : ''"
                                                    x-on:change="setDesign(field.key, $event.target.value)">
                                                <template x-for="option in field.options" x-bind:key="'option:' + option.value">
                                                    <option x-bind:value="option.value"
                                                            x-bind:selected="option.value === designValue(field.key)"
                                                            x-text="option.label"></option>
                                                </template>
                                            </select>

                                            <p x-show="fieldError('design.' + field.key)" class="text-xs font-medium text-cidst-danger" x-text="fieldError('design.' + field.key)"></p>
                                        </div>
                                    </template>
                                </fieldset>
                            </template>
                        </div>
                    </template>
                </aside>
            </div>
        </div>
    </template>
</x-admin.layout>
