<?php

namespace App\Services\PageBuilder;

use App\Blocks\BlockRegistry;
use App\Contracts\DeclaresMediaFields;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use App\Services\BlockMediaService;
use App\Support\PublicPageCache;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Synchronise les blocs racine d'une page avec la liste envoyee par le
 * Page Builder : creation, modification, reordonnancement, suppression.
 *
 * Regle de securite : liste blanche. Un type absent du catalogue de champs
 * (accordeon et tout type futur) n'est jamais
 * modifie ni supprime ici : seul son ordre change. Rien n'est ecrit
 * tant que tous les blocs du payload ne sont pas valides.
 *
 * Un bloc conteneur porte aussi ses enfants : la cle `children` du payload est alors la
 * liste complete et ordonnee de ses blocs (absente = enfants intacts). Deux formes :
 *  - colonnes : des feuilles, chacune dans sa colonne (slot_index) ;
 *  - accordeon : des items (type accordeon_item, titre), chacun portant `children`, la liste
 *    de ses feuilles. La position d'un item donne son slot_index et son ordre.
 * Profondeur maximale : racine > item > feuille. Les feuilles sont limitees aux types de
 * config('page_blocks.nestable_in_columns') presents au catalogue : jamais un conteneur.
 */
class BlockSyncService
{
    /** Type interne des items d'un accordeon (absent du catalogue : jamais cree seul). */
    public const ITEM_TYPE = 'accordeon_item';

    /** Nombre maximal d'images d'une galerie (limite de la galerie du Builder). */
    public const MAX_GALLERY_ITEMS = 20;

    public function __construct(private BlockMediaService $blockMedia) {}

    /**
     * @param  list<array{id?: int|null, type: string, data?: array|null}>  $items  blocs dans l'ordre voulu
     * @param  (Closure(int): void)|null  $beforeDeleting  appelee dans la transaction avec le nombre de blocs a supprimer ; peut lever pour tout annuler
     * @return list<array<string, mixed>> blocs racine apres sauvegarde (id, type, order ; + children pour un conteneur)
     */
    public function sync(Page $page, array $items, ?string $expectedVersion = null, ?Closure $beforeDeleting = null): array
    {
        $blocks = DB::transaction(function () use ($page, $items, $expectedVersion, $beforeDeleting) {
            Page::query()->whereKey($page->getKey())->lockForUpdate()->first();

            if ($expectedVersion !== null && ! hash_equals($this->version($page), $expectedVersion)) {
                throw new StaleBuilderException;
            }

            $roots = $page->blocks()->whereNull('parent_id')->orderBy('order')->get()->keyBy('id');

            $this->assertIdsAreRootBlocksOfPage($items, $roots);
            $plan = $this->plan($items, $roots);

            $deletions = $this->countDeletions($plan, $roots);

            if ($deletions > 0 && $beforeDeleting !== null) {
                $beforeDeleting($deletions);
            }

            $this->apply($page, $plan, $roots);

            return $this->savedTree($page);
        });

        // Apres le commit (les observers de PageBlock tournent avant) : evite qu'une requete
        // concurrente remette en cache l'ancien contenu entre l'invalidation et le commit.
        PublicPageCache::forgetAll();

        return $blocks;
    }

    /** Refuse (sans rien ecrire) tout id hors des blocs racine de la page, ou en double. */
    private function assertIdsAreRootBlocksOfPage(array $items, Collection $roots): void
    {
        $seen = [];

        foreach ($items as $i => $item) {
            $id = $item['id'] ?? null;

            if ($id === null) {
                continue;
            }

            if (! $roots->has($id)) {
                throw ValidationException::withMessages(["blocks.$i.id" => 'Ce bloc n\'est pas un bloc racine de cette page.']);
            }

            if (isset($seen[$id])) {
                throw ValidationException::withMessages(["blocks.$i.id" => 'Ce bloc apparait plusieurs fois.']);
            }

            $seen[$id] = true;
        }
    }

    /**
     * Valide tous les blocs avant la moindre ecriture.
     *
     * @return list<array{block: ?PageBlock, type: string, data: ?array}> data null = bloc intact
     */
    private function plan(array $items, Collection $roots): array
    {
        $plan = [];

        foreach ($items as $i => $item) {
            /** @var PageBlock|null $block */
            $block = isset($item['id']) ? $roots->get($item['id']) : null;
            $type = $block->type ?? $item['type'];

            // Bloc que le builder ne connait pas : on ignore toute donnee envoyee.
            if ($block && ! $this->isEditable($type)) {
                $plan[] = ['block' => $block, 'type' => $type, 'data' => null];

                continue;
            }

            if ($block && $item['type'] !== $type) {
                throw ValidationException::withMessages(["blocks.$i.type" => 'Le type d\'un bloc existant ne peut pas changer.']);
            }

            if (! $this->isEditable($type)) {
                throw ValidationException::withMessages(["blocks.$i.type" => 'Ce type de bloc n\'est pas modifiable dans le Page Builder.']);
            }

            $entry = ['block' => $block] + $this->planLeaf("blocks.$i", $type, $item, $block);

            if (self::isContainer($type)) {
                $entry['children'] = self::containerKind($type) === 'accordion'
                    ? $this->planItems($i, $item, $block)
                    : $this->planChildren($i, $item, $block, $entry['data']);
            }

            $plan[] = $entry;
        }

        return $plan;
    }

    /**
     * Valide les donnees et le media d'un bloc feuille (racine ou enfant).
     * $path est le prefixe des erreurs : « blocks.2 » ou « blocks.2.children.0 ».
     *
     * @return array{type: string, data: array, media_id: ?int, clear_media: bool, media_items: ?array}
     */
    private function planLeaf(string $path, string $type, array $item, ?PageBlock $block): array
    {
        $data = $this->validatedData($path, $type, $item['data'] ?? [], $block);

        return [
            'type' => $type,
            'data' => $data,
            'media_id' => $this->validatedMediaId($path, $type, $item['media_id'] ?? null, $block, $data),
            'clear_media' => in_array($type, self::mediaTypes(), true) && ! $this->usesMedia($type, $data),
            'media_items' => $this->validatedMediaItems($path, $type, $item['media_items'] ?? null, $block),
        ];
    }

    /**
     * Enfants d'un bloc conteneur : null = cle absente, enfants intacts.
     * Sinon la liste est autoritaire : `items` (crees ou modifies, avec leur colonne)
     * et `removed` (blocs editables absents de la liste). Un enfant d'un type que le
     * builder ne connait pas n'est jamais touche.
     *
     * @return array{items: list<array<string, mixed>>, removed: Collection<int, PageBlock>}|null
     */
    private function planChildren(int $index, array $item, ?PageBlock $parent, array $parentData): ?array
    {
        $list = $item['children'] ?? null;

        if ($list === null) {
            return null;
        }

        $count = (int) ($parentData['column_count'] ?? 0);
        $existing = $parent ? $parent->children()->get()->keyBy('id') : new Collection;
        $nestable = self::nestableTypes();
        $seen = [];
        $items = [];

        foreach (array_values($list) as $j => $child) {
            $path = "blocks.$index.children.$j";
            $id = $child['id'] ?? null;
            $block = null;

            if ($id !== null) {
                $block = $existing->get($id) ?? throw ValidationException::withMessages(["$path.id" => 'Ce bloc n\'est pas dans ce bloc colonnes.']);

                if (isset($seen[$id])) {
                    throw ValidationException::withMessages(["$path.id" => 'Ce bloc apparait plusieurs fois.']);
                }

                $seen[$id] = true;
            }

            $type = $block->type ?? $child['type'];

            if ($block && $child['type'] !== $type) {
                throw ValidationException::withMessages(["$path.type" => 'Le type d\'un bloc existant ne peut pas changer.']);
            }

            if (! in_array($type, $nestable, true)) {
                throw ValidationException::withMessages(["$path.type" => 'Ce type de bloc ne peut pas etre place dans une colonne.']);
            }

            if ((int) $child['slot_index'] >= $count) {
                throw ValidationException::withMessages(["blocks.$index.data.column_count" => 'Deplacez ou supprimez d\'abord les blocs des colonnes retirees.']);
            }

            $items[] = ['block' => $block, 'slot' => (int) $child['slot_index']] + $this->planLeaf($path, $type, $child, $block);
        }

        return [
            'items' => $items,
            'removed' => $existing->filter(fn (PageBlock $block) => ! isset($seen[$block->id]) && $this->isEditable($block->type))->values(),
        ];
    }

    /**
     * Items d'un accordeon : null = cle absente, items intacts. Sinon la liste est autoritaire.
     * Chaque item est valide (titre), puis son contenu ; la position donne la colonne (slot_index).
     *
     * @return array{items: list<array<string, mixed>>, removed: Collection<int, PageBlock>}|null
     */
    private function planItems(int $index, array $item, ?PageBlock $accordion): ?array
    {
        $list = $item['children'] ?? null;

        if ($list === null) {
            return null;
        }

        $existing = PageBlock::query()->where('parent_id', $accordion->id ?? 0)->where('type', self::ITEM_TYPE)->get()->keyBy('id');
        $seen = [];
        $items = [];

        foreach (array_values($list) as $j => $child) {
            $path = "blocks.$index.children.$j";
            $id = $child['id'] ?? null;
            $block = null;

            if ($id !== null) {
                $block = $existing->get($id) ?? throw ValidationException::withMessages(["$path.id" => 'Cet item n\'est pas dans cet accordeon.']);

                if (isset($seen[$id])) {
                    throw ValidationException::withMessages(["$path.id" => 'Cet item apparait plusieurs fois.']);
                }

                $seen[$id] = true;
            }

            if ($child['type'] !== self::ITEM_TYPE) {
                throw ValidationException::withMessages(["$path.type" => 'Un accordeon ne contient que des items.']);
            }

            $items[] = ['block' => $block, 'slot' => $j]
                + $this->planLeaf($path, self::ITEM_TYPE, $child, $block)
                + ['children' => $this->planContents($path, $child, $block)];
        }

        return [
            'items' => $items,
            'removed' => $existing->filter(fn (PageBlock $block) => ! isset($seen[$block->id]))->values(),
        ];
    }

    /**
     * Contenu d'un item : meme forme que les enfants d'une colonne (tous dans la colonne 0, ordre de la liste).
     * Un bloc de type inconnu du builder n'est jamais touche.
     *
     * @return array{items: list<array<string, mixed>>, removed: Collection<int, PageBlock>}|null
     */
    private function planContents(string $itemPath, array $item, ?PageBlock $itemBlock): ?array
    {
        $list = $item['children'] ?? null;

        if ($list === null) {
            return null;
        }

        $existing = PageBlock::query()->where('parent_id', $itemBlock->id ?? 0)->get()->keyBy('id');
        $nestable = self::nestableTypes();
        $seen = [];
        $items = [];

        foreach (array_values($list) as $k => $content) {
            $path = "$itemPath.children.$k";
            $id = $content['id'] ?? null;
            $block = null;

            if ($id !== null) {
                $block = $existing->get($id) ?? throw ValidationException::withMessages(["$path.id" => 'Ce bloc n\'est pas dans cet item.']);

                if (isset($seen[$id])) {
                    throw ValidationException::withMessages(["$path.id" => 'Ce bloc apparait plusieurs fois.']);
                }

                $seen[$id] = true;
            }

            $type = $block->type ?? $content['type'];

            if ($block && $content['type'] !== $type) {
                throw ValidationException::withMessages(["$path.type" => 'Le type d\'un bloc existant ne peut pas changer.']);
            }

            if (! in_array($type, $nestable, true)) {
                throw ValidationException::withMessages(["$path.type" => 'Ce type de bloc ne peut pas etre place dans un item d\'accordeon.']);
            }

            $items[] = ['block' => $block, 'slot' => 0] + $this->planLeaf($path, $type, $content, $block);
        }

        return [
            'items' => $items,
            'removed' => $existing->filter(fn (PageBlock $block) => ! isset($seen[$block->id]) && $this->isEditable($block->type))->values(),
        ];
    }

    private function validatedData(string $path, string $type, array $input, ?PageBlock $block): array
    {
        $rules = BlockRegistry::rulesFor($type);
        $mediaFields = $rules instanceof DeclaresMediaFields ? $rules->mediaFields() : [];
        $fieldRules = array_filter(
            $rules->rules($block === null, $block),
            fn (string $key) => ! $this->isMediaRuleKey($key, $mediaFields),
            ARRAY_FILTER_USE_KEY,
        );
        $validator = Validator::make($input, $fieldRules, $rules->messages());

        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->messages() as $field => $messages) {
                $errors["$path.data.$field"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $data = array_merge($validator->validated(), $rules->casts(Request::create('/', 'POST', $input)));

        return $this->blockMedia->stripMediaFields($data, $type);
    }

    /**
     * media_id : media choisi dans la mediatheque (types a media unique).
     * Obligatoire tant que le bloc n'en a pas ; absent ensuite = le media actuel est conserve.
     * Un type dont le media depend d'un champ (video : source « upload ») ne demande rien
     * quand ce champ vaut autre chose.
     */
    private function validatedMediaId(string $path, string $type, mixed $mediaId, ?PageBlock $block, array $data): ?int
    {
        if (! in_array($type, self::mediaTypes(), true) || ! $this->usesMedia($type, $data)) {
            return null;
        }

        $kind = self::mediaKind($type);
        $label = $kind === 'video' ? 'une video' : 'une image';

        if ($mediaId === null || $mediaId === '') {
            // Un bloc dont le media est conditionnel (video) doit en avoir un des que la condition est vraie.
            $conditional = isset(BlockFieldCatalog::for($type)['mediaWhen']);

            if (($block === null || ($conditional && ! $block->media()->exists())) && ! $this->mediaIsOptional($type, $data)) {
                throw ValidationException::withMessages(["$path.media_id" => "Choisissez $label dans la mediatheque."]);
            }

            return null;
        }

        $valid = Media::query()->whereKey((int) $mediaId)->where('mime_type', 'like', $kind.'/%')->exists();

        if (! $valid) {
            throw ValidationException::withMessages(["$path.media_id" => ucfirst($label).' introuvable : choisissez-en une dans la mediatheque.']);
        }

        return (int) $mediaId;
    }

    /** Une regle est-elle celle d'un champ media (« images ») ou de ses elements (« images.* ») ? */
    private function isMediaRuleKey(string $key, array $mediaFields): bool
    {
        foreach ($mediaFields as $field) {
            if ($key === $field || str_starts_with($key, $field.'.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * media_items : liste ordonnee des images d'une galerie, choisies dans la mediatheque.
     * Obligatoire pour un nouveau bloc ; absente ensuite = les images actuelles sont conservees.
     * Presente, elle remplace la liste : 1 a 20 images distinctes, toutes des images.
     *
     * @return list<array{id: int, alt: ?string, caption: ?string}>|null null = rien a changer
     */
    private function validatedMediaItems(string $path, string $type, mixed $items, ?PageBlock $block): ?array
    {
        if (! in_array($type, self::galleryTypes(), true)) {
            return null;
        }

        $error = fn (string $message) => ValidationException::withMessages(["$path.media_items" => $message]);

        if ($items === null) {
            return $block === null ? throw $error('Choisissez au moins une image dans la mediatheque.') : null;
        }

        $list = array_values(array_map(fn (array $item) => [
            'id' => (int) $item['id'],
            'alt' => $item['alt'] ?? null,
            'caption' => $item['caption'] ?? null,
        ], $items));
        $ids = array_column($list, 'id');

        if ($list === []) {
            throw $error('Choisissez au moins une image dans la mediatheque.');
        }

        if (count($list) > self::MAX_GALLERY_ITEMS) {
            throw $error('Une galerie contient au plus '.self::MAX_GALLERY_ITEMS.' images.');
        }

        if (count(array_unique($ids)) !== count($ids)) {
            throw $error('Une image ne peut figurer qu\'une fois dans la galerie.');
        }

        $found = Media::query()->whereIn('id', $ids)->where('mime_type', 'like', 'image/%')->count();

        if ($found !== count($ids)) {
            throw $error('Image introuvable : choisissez des images dans la mediatheque.');
        }

        return $list;
    }

    /** Le bloc garde-t-il un media avec ces donnees ? (video en lien externe : non). */
    private function usesMedia(string $type, array $data): bool
    {
        if (! in_array($type, self::mediaTypes(), true)) {
            return false;
        }

        foreach (BlockFieldCatalog::for($type)['mediaWhen'] ?? [] as $key => $expected) {
            if (($data[$key] ?? null) !== $expected) {
                return false;
            }
        }

        return true;
    }

    /** Le media est-il facultatif a la creation ? (banniere_hero a fond uni). */
    private function mediaIsOptional(string $type, array $data): bool
    {
        $when = BlockFieldCatalog::for($type)['mediaOptionalWhen'] ?? [];

        foreach ($when as $key => $expected) {
            if (($data[$key] ?? null) !== $expected) {
                return false;
            }
        }

        return $when !== [];
    }

    /** Nombre de blocs editables que apply() va supprimer : racines absentes du plan et enfants retires. */
    private function countDeletions(array $plan, Collection $roots): int
    {
        $keptIds = collect($plan)->pluck('block.id')->filter()->all();

        $removedRoots = $roots
            ->filter(fn (PageBlock $block) => ! in_array($block->id, $keptIds, true) && $this->isEditable($block->type))
            ->count();

        $removedChildren = collect($plan)->sum(fn (array $entry) => $this->countRemoved($entry['children'] ?? null));

        return $removedRoots + $removedChildren;
    }

    /**
     * Blocs que retire une liste d'enfants : ceux qui en disparaissent, plus ceux retires
     * du contenu des items conserves.
     *
     * @param  array{items: list<array<string, mixed>>, removed: Collection<int, PageBlock>}|null  $children
     */
    private function countRemoved(?array $children): int
    {
        if ($children === null) {
            return 0;
        }

        $count = $children['removed']->count();

        foreach ($children['items'] as $item) {
            $count += $this->countRemoved($item['children'] ?? null);
        }

        return $count;
    }

    private function apply(Page $page, array $plan, Collection $roots): void
    {
        $order = 0;
        $keptIds = [];

        foreach ($plan as $entry) {
            $attributes = ['order' => $order++];

            if ($entry['data'] !== null) {
                $attributes['data'] = $entry['data'];
            }

            if ($entry['block']) {
                $entry['block']->update($attributes);
                if ($entry['clear_media'] ?? false) {
                    $this->blockMedia->clearMedia($entry['block']);
                }
                $this->attachChosenMedia($entry['block'], $entry['media_id'] ?? null);
                $this->syncGalleryItems($entry['block'], $entry['media_items'] ?? null);
                $this->applyContainer($page, $entry['block'], $entry['children'] ?? null);
                $keptIds[] = $entry['block']->id;
            } else {
                $created = $page->blocks()->create($attributes + ['type' => $entry['type']]);
                $this->attachChosenMedia($created, $entry['media_id'] ?? null);
                $this->syncGalleryItems($created, $entry['media_items'] ?? null);
                $this->applyContainer($page, $created, $entry['children'] ?? null);
            }
        }

        // Blocs racine absents du payload : un type editable est supprime, les
        // autres sont conserves et places a la suite, dans leur ordre actuel.
        foreach ($roots as $block) {
            if (in_array($block->id, $keptIds, true)) {
                continue;
            }

            if ($this->isEditable($block->type)) {
                $this->deleteWithChildren($block);
            } else {
                $block->update(['order' => $order++]);
            }
        }
    }

    /** Applique les enfants d'un conteneur selon sa forme : items d'accordeon ou blocs par colonne. */
    private function applyContainer(Page $page, PageBlock $container, ?array $children): void
    {
        if ($children === null) {
            return;
        }

        if (self::containerKind($container->type) === 'accordion') {
            $this->applyItems($page, $container, $children);
        } else {
            $this->applyChildren($page, $container, $children);
        }
    }

    /**
     * Cree, modifie et reordonne les items (position = slot_index = ordre), applique le contenu
     * de chacun, puis supprime les items retires avec leur contenu.
     *
     * @param  array{items: list<array<string, mixed>>, removed: Collection<int, PageBlock>}  $items
     */
    private function applyItems(Page $page, PageBlock $accordion, array $items): void
    {
        foreach ($items['items'] as $item) {
            $attributes = ['order' => $item['slot'], 'slot_index' => $item['slot'], 'data' => $item['data']];

            if ($item['block']) {
                $block = $item['block'];
                $block->update($attributes);
            } else {
                $block = PageBlock::query()->create($attributes + ['page_id' => $page->getKey(), 'parent_id' => $accordion->id, 'type' => self::ITEM_TYPE]);
            }

            $this->applyChildren($page, $block, $item['children'] ?? null);
        }

        foreach ($items['removed'] as $removed) {
            $this->deleteWithChildren($removed);
        }
    }

    /**
     * Cree, modifie et reordonne les enfants (ordre par colonne), puis supprime les retires.
     * La suppression vient en dernier : un media deplace d'un enfant retire vers un nouvel
     * enfant ne doit pas etre purge avant d'etre rattache.
     *
     * @param  array{items: list<array<string, mixed>>, removed: Collection<int, PageBlock>}|null  $children
     */
    private function applyChildren(Page $page, PageBlock $parent, ?array $children): void
    {
        if ($children === null) {
            return;
        }

        $orders = [];

        foreach ($children['items'] as $item) {
            $slot = $item['slot'];
            $orders[$slot] = ($orders[$slot] ?? -1) + 1;
            $attributes = ['order' => $orders[$slot], 'slot_index' => $slot, 'data' => $item['data']];

            if ($item['block']) {
                $block = $item['block'];
                $block->update($attributes);

                if ($item['clear_media']) {
                    $this->blockMedia->clearMedia($block);
                }
            } else {
                $block = $page->blocks()->create($attributes + ['type' => $item['type'], 'parent_id' => $parent->id]);
            }

            $this->attachChosenMedia($block, $item['media_id']);
            $this->syncGalleryItems($block, $item['media_items']);
        }

        foreach ($children['removed'] as $removed) {
            $removed->detachAndPruneOrphanMedia($removed);
            $removed->delete();
        }
    }

    /** Supprime un bloc et tous ses descendants, en purgeant les medias devenus orphelins. */
    private function deleteWithChildren(PageBlock $block): void
    {
        foreach (PageBlock::query()->where('parent_id', $block->id)->get() as $child) {
            $this->deleteWithChildren($child);
        }

        $block->detachAndPruneOrphanMedia($block);
        $block->delete();
    }

    /**
     * Blocs racine apres sauvegarde. Un conteneur ajoute `children` (ses enfants editables
     * par colonne puis par ordre ; pour un accordeon, ses items, chacun avec ses blocs) :
     * le builder y relit les ids des enfants crees.
     *
     * @return list<array<string, mixed>>
     */
    private function savedTree(Page $page): array
    {
        $children = $page->blocks()->whereNotNull('parent_id')->whereIn('type', [...self::editableTypes(), self::ITEM_TYPE])
            ->reorder('slot_index')->orderBy('order')->orderBy('id')
            ->get(['id', 'parent_id', 'type', 'slot_index', 'order'])
            ->groupBy('parent_id');

        return $page->blocks()->whereNull('parent_id')->orderBy('order')->get(['id', 'type', 'order'])
            ->map(function (PageBlock $block): array {
                return $block->toArray();
            })
            ->map(function (array $block) use ($children): array {
                if (! self::isContainer($block['type'])) {
                    return $block;
                }

                $block['children'] = $this->savedChildren($children, $block['id']);

                return $block;
            })
            ->values()->all();
    }

    private function attachChosenMedia(PageBlock $block, ?int $mediaId): void
    {
        if ($mediaId !== null) {
            $this->blockMedia->attachExisting($block, $mediaId, self::mediaKind($block->type));
        }
    }

    /** @param  list<array{id: int, alt: ?string, caption: ?string}>|null  $items */
    private function syncGalleryItems(PageBlock $block, ?array $items): void
    {
        if ($items !== null) {
            $this->blockMedia->syncGallery($block, $items);
        }
    }

    /**
     * Enfants d'un bloc dans l'arbre sauvegarde ; un item d'accordeon porte aussi ses blocs.
     *
     * @return list<array<string, mixed>>
     */
    private function savedChildren(BaseCollection $children, int $parentId): array
    {
        return ($children->get($parentId) ?? collect())
            ->map(function (PageBlock $child) use ($children): array {
                $node = ['id' => $child->id, 'type' => $child->type, 'slot_index' => $child->slot_index, 'order' => $child->order];

                if ($child->type === self::ITEM_TYPE) {
                    $node['children'] = $this->savedChildren($children, $child->id);
                }

                return $node;
            })
            ->values()->all();
    }

    /** Empreinte de l'etat des blocs racine editables (detecte une sauvegarde depuis un builder perime). */
    public function version(Page $page): string
    {
        $state = $page->blocks()
            ->whereNull('parent_id')
            ->whereIn('type', self::editableTypes())
            ->with(['media', 'children.media', 'children.children.media'])
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->map(fn (PageBlock $block) => [
                $block->id,
                $block->type,
                $block->order,
                $this->canonical($block->data ?? []),
                $block->media->map(fn (Media $media) => [$media->id, data_get($media, 'pivot.alt'), data_get($media, 'pivot.caption')])->all(),
                $block->children->sortBy([['slot_index', 'asc'], ['order', 'asc'], ['id', 'asc']])->map(fn (PageBlock $child) => [
                    $child->id,
                    $child->type,
                    $child->slot_index,
                    $child->order,
                    $this->canonical($child->data ?? []),
                    $child->media->map(fn (Media $media) => [$media->id, data_get($media, 'pivot.alt'), data_get($media, 'pivot.caption')])->all(),
                    $child->getRelation('children')->sortBy([['order', 'asc'], ['id', 'asc']])->map(fn (PageBlock $content) => [
                        $content->id,
                        $content->type,
                        $content->order,
                        $this->canonical($content->data ?? []),
                        $content->getRelation('media')->map(fn (Media $media) => [$media->id, data_get($media, 'pivot.alt'), data_get($media, 'pivot.caption')])->all(),
                    ])->values()->all(),
                ])->values()->all(),
            ])
            ->all();

        return sha1(json_encode($state, JSON_THROW_ON_ERROR));
    }

    /** Trie les cles des tableaux associatifs : l'ordre des cles JSON ne doit pas changer l'empreinte. */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(fn ($item) => $this->canonical($item), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /** Types editables : cles du catalogue (source unique). */
    public static function editableTypes(): array
    {
        return array_keys(BlockFieldCatalog::all());
    }

    /** Types a image unique : entrees du catalogue marquees media. */
    public static function mediaTypes(): array
    {
        return array_keys(array_filter(BlockFieldCatalog::all(), fn (array $definition) => $definition['media'] ?? false));
    }

    /** Types a liste d'images : entrees du catalogue marquees mediaMultiple. */
    public static function galleryTypes(): array
    {
        return array_keys(array_filter(BlockFieldCatalog::all(), fn (array $definition) => $definition['mediaMultiple'] ?? false));
    }

    /** Types conteneurs : entrees du catalogue marquees container (colonnes, accordeon). */
    public static function containerTypes(): array
    {
        return array_keys(array_filter(BlockFieldCatalog::all(), fn (array $definition) => isset($definition['container'])));
    }

    /** Types autorisables dans une colonne : liste de la config, limitee aux types editables. */
    public static function nestableTypes(): array
    {
        return array_values(array_intersect((array) config('page_blocks.nestable_in_columns'), self::editableTypes()));
    }

    private static function isContainer(string $type): bool
    {
        return in_array($type, self::containerTypes(), true);
    }

    /** Forme des enfants d'un conteneur : « columns » (blocs par colonne) ou « accordion » (items). */
    private static function containerKind(string $type): ?string
    {
        return BlockFieldCatalog::all()[$type]['container'] ?? null;
    }

    /** Nature du media d'un type a media unique : « image » (defaut) ou « video ». */
    public static function mediaKind(string $type): string
    {
        return BlockFieldCatalog::for($type)['mediaKind'] ?? 'image';
    }

    private function isEditable(string $type): bool
    {
        return in_array($type, self::editableTypes(), true);
    }
}
