<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBuilderRequest;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PdfDocument;
use App\Models\SiteSetting;
use App\Services\DeleteCodeVerifier;
use App\Services\PageBuilder\BlockFieldCatalog;
use App\Services\PageBuilder\BlockSyncService;
use App\Services\PageBuilder\StaleBuilderException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** Page Builder : seconde interface d'edition des blocs racine d'une page. */
class PageBuilderController extends Controller
{
    public function show(Page $page, BlockSyncService $sync, DeleteCodeVerifier $verifier): View
    {
        $labels = config('page_blocks.types');

        $blocks = $page->blocks()
            ->whereNull('parent_id')
            ->withCount('children')
            ->with(['media', 'children.media', 'children.children.media'])
            ->orderBy('order')
            ->get()
            ->map(fn (PageBlock $block) => $this->blockPayload($block, $page, $labels))
            ->all();

        $types = collect(BlockFieldCatalog::all())
            ->map(fn (array $definition, string $type) => $this->withOptions($definition) + ['label' => $labels[$type] ?? $type])
            ->all();

        return view('admin.pages.builder', [
            'page' => $page,
            'builder' => [
                'saveUrl' => route('admin.pages.builder.save', $page),
                'classicUrl' => route('admin.pages.blocks.index', $page),
                'types' => $types,
                'nestableTypes' => BlockSyncService::nestableTypes(),
                'blocks' => $blocks,
                'version' => $sync->version($page),
                'requiresDeleteCode' => $verifier->isRequiredFor(auth()->user()),
                'pdfUploadUrl' => route('admin.pages.builder.pdf.store', $page),
                'pdfMaxCount' => (int) config('media.max_pdfs', 10),
                'pdfMaxFileBytes' => (int) config('media.max_pdf_upload_kb') * 1024,
                'pdfWatermarkDefault' => (bool) SiteSetting::current()->pdf_watermark_default_enabled,
            ],
        ]);
    }

    /**
     * Donnees d'un bloc pour le builder. Un bloc que le builder ne connait pas est verrouille :
     * ses donnees ne sont jamais exposees. Un conteneur expose ses enfants, rendus de la meme facon.
     *
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private function blockPayload(PageBlock $block, Page $page, array $labels, bool $nested = false): array
    {
        $editable = in_array($block->type, BlockSyncService::editableTypes(), true);

        $base = [
            'id' => $block->id,
            'type' => $block->type,
            'label' => $labels[$block->type] ?? $block->type,
            'locked' => ! $editable,
        ];

        if ($nested) {
            $base['slot_index'] = $block->slot_index;
        }

        if (! $editable) {
            return $base + ['childrenCount' => $nested ? 0 : $block->children_count] + ($nested ? [] : [
                'editUrl' => route('admin.pages.blocks.edit', [$page, $block->id]),
            ]);
        }

        $payload = $base + ['data' => $block->data ?? []] + $this->mediaPayload($block);

        if (! $nested && in_array($block->type, BlockSyncService::containerTypes(), true)) {
            $payload['children'] = $block->children
                ->sortBy([['slot_index', 'asc'], ['order', 'asc'], ['id', 'asc']])
                ->map(fn (PageBlock $child) => $child->type === BlockSyncService::ITEM_TYPE
                    ? $this->itemPayload($child, $page, $labels)
                    : $this->blockPayload($child, $page, $labels, true))
                ->values()->all();
        }

        return $payload;
    }

    /**
     * Item d'accordeon : un titre et la liste de ses blocs de contenu. Les relations
     * `children` et `media` sont chargees par show().
     *
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private function itemPayload(PageBlock $item, Page $page, array $labels): array
    {
        return [
            'id' => $item->id,
            'type' => BlockSyncService::ITEM_TYPE,
            'label' => (string) config('page_blocks.internal_types.'.BlockSyncService::ITEM_TYPE),
            'locked' => false,
            'slot_index' => $item->slot_index,
            'editUrl' => route('admin.pages.blocks.items.edit', [$page, $item->parent_id, $item->id]),
            'data' => $item->data ?? [],
            'children' => $item->getRelation('children')
                ->sortBy([['order', 'asc'], ['id', 'asc']])
                ->map(fn (PageBlock $content) => $this->blockPayload($content, $page, $labels, true))
                ->values()->all(),
        ];
    }

    /** Remplit les listes de choix dynamiques d'un type (champ `optionsFrom`). */
    private function withOptions(array $definition): array
    {
        $definition['fields'] = array_map(function (array $field) {
            if (($field['optionsFrom'] ?? null) === 'pdf_documents') {
                $documents = PdfDocument::query()->orderBy('title')->get(['id', 'title'])
                    ->map(fn (PdfDocument $document): array => ['value' => $document->id, 'label' => $document->title])
                    ->all();
                $field['options'] = [['value' => '', 'label' => '-- Choisir --'], ...$documents];
            }

            return $field;
        }, $definition['fields']);

        return $definition;
    }

    /**
     * Image actuelle des blocs a image unique (null si aucune), ou liste ordonnee des images
     * d'une galerie avec alt et legende. Aucune cle pour les autres types.
     */
    private function mediaPayload(PageBlock $block): array
    {
        if (in_array($block->type, BlockSyncService::galleryTypes(), true)) {
            return ['mediaItems' => $block->getRelation('media')->map(fn (Media $media) => [
                'id' => $media->id,
                'url' => $media->thumbnail_url,
                'name' => $media->original_name,
                'alt' => data_get($media, 'pivot.alt'),
                'caption' => data_get($media, 'pivot.caption'),
            ])->values()->all()];
        }

        if (! in_array($block->type, BlockSyncService::mediaTypes(), true)) {
            return [];
        }

        $media = $block->media->first();

        return ['media' => $media ? [
            'id' => $media->id,
            'url' => BlockSyncService::mediaKind($block->type) === 'video' ? ($media->preview_url ?? '') : $media->thumbnail_url,
            'name' => $media->original_name,
        ] : null];
    }

    /** Remet en ordre (cles numeriques) les enfants d'un bloc, puis ceux de chaque enfant. */
    private function inOrder(array $block): array
    {
        if (isset($block['children'])) {
            $block['children'] = collect($block['children'])->sortKeys()->values()
                ->map(fn (array $child) => $this->inOrder($child))
                ->all();
        }

        return $block;
    }

    public function save(SaveBuilderRequest $request, Page $page, BlockSyncService $sync, DeleteCodeVerifier $verifier): JsonResponse
    {
        $payload = $request->validated();

        // validated() reconstruit le tableau regle par regle : un nouveau bloc (sans id) arrive apres les blocs qui en ont.
        // On remet les blocs dans l'ordre du payload (cles numeriques) avant de synchroniser.
        // Meme remise en ordre, a chaque niveau, pour les enfants d'un conteneur (et le contenu de ses items).
        $items = collect($payload['blocks'])->sortKeys()->values()
            ->map(fn (array $item) => $this->inOrder($item))
            ->all();

        try {
            $blocks = $sync->sync($page, $items, $payload['version'] ?? null, function () use ($request, $verifier) {
                $error = $verifier->check($request);

                if ($error !== null) {
                    throw ValidationException::withMessages(['delete_code' => $error]);
                }
            });
        } catch (StaleBuilderException $e) {
            return response()->json(['success' => false, 'code' => 'stale', 'message' => $e->getMessage()], 409);
        }

        return response()->json([
            'success' => true,
            'blocks' => $blocks,
            'version' => $sync->version($page),
        ]);
    }
}
