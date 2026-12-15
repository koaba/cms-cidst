<?php

namespace App\Services\PageBuilder;

use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use App\Services\BlockMediaService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Ecrit en base un plan valide par BlockPlanner, relit l'arbre sauvegarde et calcule
 * l'empreinte de l'etat des blocs (detection d'un builder perime).
 * BlockSyncService l'appelle dans sa transaction : rien n'est ecrit hors de celle-ci.
 */
class BlockApplier
{
    public function __construct(private BlockMediaService $blockMedia) {}

    /**
     * Ecrit un plan produit par BlockPlanner : cree, modifie et reordonne les blocs racine
     * et leurs enfants, puis supprime les blocs editables absents du plan.
     * A appeler dans la transaction de BlockSyncService::sync.
     */
    public function apply(Page $page, array $plan, Collection $roots): void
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

            if (BlockSyncService::isEditable($block->type)) {
                $this->deleteWithChildren($block);
            } else {
                $block->update(['order' => $order++]);
            }
        }
    }

    /**
     * Blocs racine apres sauvegarde. Un conteneur ajoute `children` (ses enfants editables
     * par colonne puis par ordre ; pour un accordeon, ses items, chacun avec ses blocs) :
     * le builder y relit les ids des enfants crees.
     *
     * @return list<array<string, mixed>>
     */
    public function savedTree(Page $page): array
    {
        $children = $page->blocks()->whereNotNull('parent_id')->whereIn('type', [...BlockSyncService::editableTypes(), BlockSyncService::ITEM_TYPE])
            ->reorder('slot_index')->orderBy('order')->orderBy('id')
            ->get(['id', 'parent_id', 'type', 'slot_index', 'order'])
            ->groupBy('parent_id');

        return $page->blocks()->whereNull('parent_id')->orderBy('order')->get(['id', 'type', 'order'])
            ->map(function (PageBlock $block): array {
                return $block->toArray();
            })
            ->map(function (array $block) use ($children): array {
                if (! BlockSyncService::isContainer($block['type'])) {
                    return $block;
                }

                $block['children'] = $this->savedChildren($children, $block['id']);

                return $block;
            })
            ->values()->all();
    }

    /** Empreinte de l'etat des blocs racine editables (detecte une sauvegarde depuis un builder perime). */
    public function version(Page $page): string
    {
        $state = $page->blocks()
            ->whereNull('parent_id')
            ->whereIn('type', BlockSyncService::editableTypes())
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

    /** Applique les enfants d'un conteneur selon sa forme : items d'accordeon ou blocs par colonne. */
    private function applyContainer(Page $page, PageBlock $container, ?array $children): void
    {
        if ($children === null) {
            return;
        }

        if (BlockSyncService::containerKind($container->type) === 'accordion') {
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
                $block = PageBlock::query()->create($attributes + ['page_id' => $page->getKey(), 'parent_id' => $accordion->id, 'type' => BlockSyncService::ITEM_TYPE]);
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

    private function attachChosenMedia(PageBlock $block, ?int $mediaId): void
    {
        if ($mediaId !== null) {
            $this->blockMedia->attachExisting($block, $mediaId, BlockSyncService::mediaKind($block->type));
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

                if ($child->type === BlockSyncService::ITEM_TYPE) {
                    $node['children'] = $this->savedChildren($children, $child->id);
                }

                return $node;
            })
            ->values()->all();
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
}
