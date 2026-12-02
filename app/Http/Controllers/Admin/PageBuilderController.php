<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBuilderRequest;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PdfDocument;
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
            ->with('media')
            ->orderBy('order')
            ->get()
            ->map(function (PageBlock $block) use ($page, $labels) {
                $editable = in_array($block->type, BlockSyncService::editableTypes(), true);

                $base = [
                    'id' => $block->id,
                    'type' => $block->type,
                    'label' => $labels[$block->type] ?? $block->type,
                    'locked' => ! $editable,
                ];

                // Un bloc verrouille n'expose jamais ses donnees au builder.
                return $base + ($editable
                    ? ['data' => $block->data ?? []] + $this->mediaPayload($block)
                    : [
                        'childrenCount' => $block->children_count,
                        'editUrl' => route('admin.pages.blocks.edit', [$page, $block->id]),
                    ]);
            })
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
                'blocks' => $blocks,
                'version' => $sync->version($page),
                'requiresDeleteCode' => $verifier->isRequiredFor(auth()->user()),
            ],
        ]);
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

    public function save(SaveBuilderRequest $request, Page $page, BlockSyncService $sync, DeleteCodeVerifier $verifier): JsonResponse
    {
        $payload = $request->validated();

        // validated() reconstruit le tableau regle par regle : un nouveau bloc (sans id) arrive apres les blocs qui en ont.
        // On remet les blocs dans l'ordre du payload (cles numeriques) avant de synchroniser.
        $items = collect($payload['blocks'])->sortKeys()->values()->all();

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
