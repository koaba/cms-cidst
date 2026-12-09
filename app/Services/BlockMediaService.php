<?php

namespace App\Services;

use App\Blocks\BlockRegistry;
use App\Contracts\DeclaresMediaFields;
use App\Models\Media;
use App\Models\PageBlock;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use InvalidArgumentException;

class BlockMediaService
{
    public function __construct(
        private MediaSyncService $mediaSync,
        private WatermarkService $watermarkService,
        private MediaUploader $uploader,
    ) {}

    public function stripMediaFields(array $data, string $type): array
    {
        $rules = BlockRegistry::rulesFor($type);

        return Arr::except($data, $rules instanceof DeclaresMediaFields ? $rules->mediaFields() : []);
    }

    public function handle(Request $request, PageBlock $block, string $type): void
    {
        match ($type) {
            'image', 'banniere_hero' => $this->handleSingleImage($request, $block),
            'video' => $this->handleVideo($request, $block),
            'galerie' => $this->handleGalerie($request, $block),
            'pdf' => $this->handlePdf($request, $block),
            default => null,
        };
    }

    /**
     * Rattache un media existant de la mediatheque a un bloc a image unique
     * (image, banniere_hero) et remplace l'ancien. Tout est valide avant la
     * moindre ecriture. L'ancien media n'est supprime que s'il n'est plus
     * utilise nulle part (meme regle que detachOwnedMedia).
     */
    public function attachExisting(PageBlock $block, int $mediaId, string $kind = 'image'): void
    {
        $media = Media::findOrFail($mediaId);

        if (! str_starts_with((string) $media->mime_type, $kind.'/')) {
            throw new InvalidArgumentException("Seul un media de type {$kind} peut etre rattache a ce bloc.");
        }

        $previousIds = $block->media()->pluck('media.id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $media->id)
            ->all();

        // Rattacher avant de detacher : un media deja en place ne doit jamais
        // passer par la suppression d'orphelin.
        $block->media()->syncWithoutDetaching([$media->id => ['order' => 0]]);

        $block->detachOwnedMedia($previousIds);
    }

    /**
     * Remplace la liste des images d'une galerie par `$items`, dans cet ordre,
     * avec alt et legende par image. Les images retirees ne sont supprimees
     * que si elles ne servent plus nulle part. Rattacher avant de detacher :
     * une image conservee ne passe jamais par la suppression d'orphelin.
     *
     * @param  list<array{id: int, alt?: string|null, caption?: string|null}>  $items
     */
    public function syncGallery(PageBlock $block, array $items): void
    {
        $pivot = [];
        foreach ($items as $position => $item) {
            $pivot[$item['id']] = ['order' => $position, 'alt' => $item['alt'] ?? null, 'caption' => $item['caption'] ?? null];
        }

        $removed = $block->media()->pluck('media.id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => isset($pivot[$id]))
            ->all();

        $block->media()->syncWithoutDetaching($pivot);
        $block->detachOwnedMedia($removed);
    }

    private function handleSingleImage(Request $request, PageBlock $block): void
    {
        if ($request->boolean('delete_image')) {
            $this->detachAll($block);
        }

        if ($request->hasFile('image')) {
            $this->detachAll($block);

            $media = $this->storeMedia($request->file('image'), 'image', watermark: $request->boolean('apply_watermark'));
            $block->media()->attach($media->id, ['order' => 0]);
        }
    }

    private function handleVideo(Request $request, PageBlock $block): void
    {
        $sourceType = $block->data['source_type'] ?? null;

        if ($request->boolean('delete_video') || $sourceType === 'url') {
            $this->detachAll($block);
        }

        if ($sourceType === 'upload' && $request->hasFile('video_file')) {
            $this->detachAll($block);

            $media = $this->storeMedia($request->file('video_file'), 'video', [
                'apply_watermark' => $request->boolean('apply_watermark'),
            ]);
            $block->media()->attach($media->id, ['order' => 0]);
        }
    }

    private function handleGalerie(Request $request, PageBlock $block): void
    {
        if ($request->filled('delete_media')) {
            $block->detachOwnedMedia($request->input('delete_media'));
        }

        if (! $request->hasFile('images')) {
            return;
        }

        $startOrder = $block->media()->count();
        $alts = $request->input('images_alt', []);
        $captions = $request->input('images_caption', []);

        foreach ($request->file('images') as $index => $file) {
            $media = $this->storeMedia($file, 'image', watermark: $request->boolean('apply_watermark'));

            $block->media()->attach($media->id, [
                'order' => $startOrder + $index,
                'alt' => $alts[$index] ?? null,
                'caption' => $captions[$index] ?? null,
            ]);
        }
    }

    private function handlePdf(Request $request, PageBlock $block): void
    {
        $data = $block->data;
        $data['pdf_document_id'] = $this->resolvePdfDocument($request);
        $block->update(['data' => $data]);
    }

    /** Detache les medias du bloc ; ceux qui ne servent plus nulle part sont supprimes. */
    public function clearMedia(PageBlock $block): void
    {
        $this->detachAll($block);
    }

    private function detachAll(PageBlock $block): void
    {
        $block->detachOwnedMedia($block->media()->pluck('media.id')->all());
    }

    public function storeMedia(UploadedFile $file, string $type, array $extra = [], bool $watermark = false): Media
    {
        return $this->uploader->fromUpload(
            $file,
            'pages',
            ['type' => $type] + $extra,
            function (string $path) use ($type, $watermark): array {
                if ($watermark) {
                    $this->watermarkService->watermarkImage($path);
                }

                // Dimensions lues apres le filigrane, sur le fichier final.
                return $type === 'image' ? MediaDimensionsReader::read($path) : [];
            },
        );
    }

    /**
     * Résout la référence PdfDocument du bloc : soit un document déjà
     * existant sélectionné en bibliothèque, soit un nouveau document créé
     * à la volée (voir createPdfDocument()).
     */
    private function resolvePdfDocument(Request $request): int
    {
        if ($request->input('pdf_source') === 'existing') {
            return (int) $request->input('pdf_document_id');
        }

        return $this->createPdfDocument($request)->id;
    }

    /**
     * Crée un document PDF dans la catégorie « Non classé » (auto-créée) à partir des champs
     * pdf_title, pdfs et apply_watermark de la requête. Les fichiers passent par
     * MediaSyncService::syncPdfDocument(), donc par pdfCallback() : filigrane et traitement
     * différé sont ceux du module Documents PDF. Point d'entrée commun du bloc classique et
     * de l'envoi depuis le Page Builder.
     */
    public function createPdfDocument(Request $request): PdfDocument
    {
        // PdfCategory::boot() régénère toujours le slug depuis 'name' à la
        // création (static::creating) : pas besoin de le passer ici.
        $category = PdfCategory::firstOrCreate(['name' => 'Non classé']);

        $document = PdfDocument::create([
            'title' => $request->input('pdf_title'),
            'pdf_category_id' => $category->id,
        ]);

        $this->mediaSync->syncPdfDocument($request, $document);

        return $document;
    }
}
