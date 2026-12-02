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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Synchronise les blocs racine d'une page avec la liste envoyee par le
 * Page Builder : creation, modification, reordonnancement, suppression.
 *
 * Regle de securite : liste blanche. Un type absent du catalogue de champs
 * (colonnes, accordeon, galerie... et tout type futur) n'est jamais
 * modifie ni supprime ici : seul son ordre change. Rien n'est ecrit
 * tant que tous les blocs du payload ne sont pas valides.
 */
class BlockSyncService
{
    /** Nombre maximal d'images d'une galerie (meme limite que l'editeur classique). */
    public const MAX_GALLERY_ITEMS = 20;

    public function __construct(private BlockMediaService $blockMedia) {}

    /**
     * @param  list<array{id?: int|null, type: string, data?: array|null}>  $items  blocs dans l'ordre voulu
     * @param  (Closure(int): void)|null  $beforeDeleting  appelee dans la transaction avec le nombre de blocs a supprimer ; peut lever pour tout annuler
     * @return list<array{id: int, type: string, order: int}> blocs racine apres sauvegarde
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

            return $page->blocks()->whereNull('parent_id')->orderBy('order')->get(['id', 'type', 'order'])->toArray();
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

            $data = $this->validatedData($i, $type, $item['data'] ?? [], $block);

            $plan[] = [
                'block' => $block,
                'type' => $type,
                'data' => $data,
                'media_id' => $this->validatedMediaId($i, $type, $item['media_id'] ?? null, $block, $data),
                'clear_media' => in_array($type, self::mediaTypes(), true) && ! $this->usesMedia($type, $data),
                'media_items' => $this->validatedMediaItems($i, $type, $item['media_items'] ?? null, $block),
            ];
        }

        return $plan;
    }

    private function validatedData(int $index, string $type, array $input, ?PageBlock $block): array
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
                $errors["blocks.$index.data.$field"] = $messages;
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
    private function validatedMediaId(int $index, string $type, mixed $mediaId, ?PageBlock $block, array $data): ?int
    {
        if (! in_array($type, self::mediaTypes(), true) || ! $this->usesMedia($type, $data)) {
            return null;
        }

        $kind = self::mediaKind($type);
        $label = $kind === 'video' ? 'une video' : 'une image';

        if ($mediaId === null || $mediaId === '') {
            // Un bloc dont le media est conditionnel (video) doit en avoir un des que la condition est vraie.
            $conditional = isset(BlockFieldCatalog::for($type)['mediaWhen']);

            if ($block === null || ($conditional && ! $block->media()->exists())) {
                throw ValidationException::withMessages(["blocks.$index.media_id" => "Choisissez $label dans la mediatheque."]);
            }

            return null;
        }

        $valid = Media::query()->whereKey((int) $mediaId)->where('mime_type', 'like', $kind.'/%')->exists();

        if (! $valid) {
            throw ValidationException::withMessages(["blocks.$index.media_id" => ucfirst($label).' introuvable : choisissez-en une dans la mediatheque.']);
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
    private function validatedMediaItems(int $index, string $type, mixed $items, ?PageBlock $block): ?array
    {
        if (! in_array($type, self::galleryTypes(), true)) {
            return null;
        }

        $error = fn (string $message) => ValidationException::withMessages(["blocks.$index.media_items" => $message]);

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

    /** Nombre de blocs racine editables absents du plan : ceux que apply() va supprimer. */
    private function countDeletions(array $plan, Collection $roots): int
    {
        $keptIds = collect($plan)->pluck('block.id')->filter()->all();

        return $roots
            ->filter(fn (PageBlock $block) => ! in_array($block->id, $keptIds, true) && $this->isEditable($block->type))
            ->count();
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
                $keptIds[] = $entry['block']->id;
            } else {
                $created = $page->blocks()->create($attributes + ['type' => $entry['type']]);
                $this->attachChosenMedia($created, $entry['media_id'] ?? null);
                $this->syncGalleryItems($created, $entry['media_items'] ?? null);
            }
        }

        // Blocs racine absents du payload : un type editable est supprime, les
        // autres sont conserves et places a la suite, dans leur ordre actuel.
        foreach ($roots as $block) {
            if (in_array($block->id, $keptIds, true)) {
                continue;
            }

            if ($this->isEditable($block->type)) {
                // Blocs feuilles : pas d'enfants, donc pas besoin de la recursion du controleur.
                $block->detachAndPruneOrphanMedia($block);
                $block->delete();
            } else {
                $block->update(['order' => $order++]);
            }
        }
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

    /** Empreinte de l'etat des blocs racine editables (detecte une sauvegarde depuis un builder perime). */
    public function version(Page $page): string
    {
        $state = $page->blocks()
            ->whereNull('parent_id')
            ->whereIn('type', self::editableTypes())
            ->with('media')
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->map(fn (PageBlock $block) => [
                $block->id,
                $block->type,
                $block->order,
                $this->canonical($block->data ?? []),
                $block->media->map(fn (Media $media) => [$media->id, data_get($media, 'pivot.alt'), data_get($media, 'pivot.caption')])->all(),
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
