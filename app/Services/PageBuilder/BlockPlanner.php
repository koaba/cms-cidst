<?php

namespace App\Services\PageBuilder;

use App\Blocks\BlockRegistry;
use App\Contracts\DeclaresMediaFields;
use App\Models\Media;
use App\Models\PageBlock;
use App\Services\BlockMediaService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Valide la liste de blocs envoyee par le Page Builder et en tire un plan, sans rien ecrire.
 * L'ecriture du plan est faite par BlockApplier ; BlockSyncService orchestre les deux.
 *
 * Forme du plan : une entree par bloc racine (block, type, data, media_id, clear_media,
 * media_items) ; un conteneur ajoute `children` (items et blocs retires). Les regles de
 * securite (liste blanche des types, enfants, medias) sont decrites dans BlockSyncService.
 */
class BlockPlanner
{
    public function __construct(private BlockMediaService $blockMedia) {}

    /** Refuse (sans rien ecrire) tout id hors des blocs racine de la page, ou en double. */
    public function assertIdsAreRootBlocksOfPage(array $items, Collection $roots): void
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
    public function plan(array $items, Collection $roots): array
    {
        $plan = [];

        foreach ($items as $i => $item) {
            /** @var PageBlock|null $block */
            $block = isset($item['id']) ? $roots->get($item['id']) : null;
            $type = $block->type ?? $item['type'];

            // Bloc que le builder ne connait pas : on ignore toute donnee envoyee.
            if ($block && ! BlockSyncService::isEditable($type)) {
                $plan[] = ['block' => $block, 'type' => $type, 'data' => null];

                continue;
            }

            if ($block && $item['type'] !== $type) {
                throw ValidationException::withMessages(["blocks.$i.type" => 'Le type d\'un bloc existant ne peut pas changer.']);
            }

            if (! BlockSyncService::isEditable($type)) {
                throw ValidationException::withMessages(["blocks.$i.type" => 'Ce type de bloc n\'est pas modifiable dans le Page Builder.']);
            }

            $entry = ['block' => $block] + $this->planLeaf("blocks.$i", $type, $item, $block);

            if (BlockSyncService::isContainer($type)) {
                $entry['children'] = BlockSyncService::containerKind($type) === 'accordion'
                    ? $this->planItems($i, $item, $block)
                    : $this->planChildren($i, $item, $block, $entry['data']);
            }

            $plan[] = $entry;
        }

        return $plan;
    }

    /** Nombre de blocs editables que apply() va supprimer : racines absentes du plan et enfants retires. */
    public function countDeletions(array $plan, Collection $roots): int
    {
        $keptIds = collect($plan)->pluck('block.id')->filter()->all();

        $removedRoots = $roots
            ->filter(fn (PageBlock $block) => ! in_array($block->id, $keptIds, true) && BlockSyncService::isEditable($block->type))
            ->count();

        $removedChildren = collect($plan)->sum(fn (array $entry) => $this->countRemoved($entry['children'] ?? null));

        return $removedRoots + $removedChildren;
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
            'clear_media' => in_array($type, BlockSyncService::mediaTypes(), true) && ! $this->usesMedia($type, $data),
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
        $nestable = BlockSyncService::nestableTypes();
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
            'removed' => $existing->filter(fn (PageBlock $block) => ! isset($seen[$block->id]) && BlockSyncService::isEditable($block->type))->values(),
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

        $existing = PageBlock::query()->where('parent_id', $accordion->id ?? 0)->where('type', BlockSyncService::ITEM_TYPE)->get()->keyBy('id');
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

            if ($child['type'] !== BlockSyncService::ITEM_TYPE) {
                throw ValidationException::withMessages(["$path.type" => 'Un accordeon ne contient que des items.']);
            }

            $items[] = ['block' => $block, 'slot' => $j]
                + $this->planLeaf($path, BlockSyncService::ITEM_TYPE, $child, $block)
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
        $nestable = BlockSyncService::nestableTypes();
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
            'removed' => $existing->filter(fn (PageBlock $block) => ! isset($seen[$block->id]) && BlockSyncService::isEditable($block->type))->values(),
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
        if (! in_array($type, BlockSyncService::mediaTypes(), true) || ! $this->usesMedia($type, $data)) {
            return null;
        }

        $kind = BlockSyncService::mediaKind($type);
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
        if (! in_array($type, BlockSyncService::galleryTypes(), true)) {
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

        if (count($list) > BlockSyncService::MAX_GALLERY_ITEMS) {
            throw $error('Une galerie contient au plus '.BlockSyncService::MAX_GALLERY_ITEMS.' images.');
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
        if (! in_array($type, BlockSyncService::mediaTypes(), true)) {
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
}
