<?php

namespace App\Traits;

use App\Models\Media;
use App\Services\MediaOverviewService;
use App\Services\MediaUploader;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Factorise les opérations communes sur une collection de médias ordonnée
 * (attacher des médias existants, uploader de nouveaux fichiers, détacher
 * en nettoyant les orphelins) pour tout modèle exposant une relation
 * media() de type morphToMany(Media::class, 'mediable')->withPivot('order').
 *
 * Utilisable par Article (galerie), Diaporama, Slider — et tout futur
 * modèle exposant le même contrat, sans dupliquer la logique dans
 * chaque contrôleur.
 *
 * Complémentaire de HasOrphanMediaCleanup : celui-ci détache TOUT
 * (utilisé à la suppression d'un modèle entier), alors que ce trait
 * gère les opérations partielles typiques d'un formulaire d'édition
 * (ajouter certains médias, en retirer d'autres, dans le même appel).
 */
trait HasOrderedMediaCollection
{
    public function attachExistingMedia(array $mediaIds): void
    {
        $order = $this->media()->count();
        foreach ($mediaIds as $mediaId) {
            if (! $this->media()->where('media.id', $mediaId)->exists()) {
                $this->media()->attach($mediaId, ['order' => $order++]);
            }
        }
    }

    /**
     * @param  Closure(string $path): (array<string, mixed>|void|null)|null  $beforeCreate  Hook optionnel exécuté sur le
     *                                                                                      fichier déjà stocké, avant la création du Media (ex: filigrane). Le hook travaille
     *                                                                                      en place sur le disque 'public' ; la taille est recalculée après son exécution pour
     *                                                                                      refléter le fichier final (un filigrane peut changer la taille du fichier).
     * @param  array  $thumbnails  Tableau optionnel de miniatures alignées par nom de fichier
     *                             original, au format [['name' => string, 'thumbnail' => string|null dataURL base64], ...].
     *                             Utilisé notamment pour les miniatures PDF générées côté navigateur (pdf.js).
     *
     * Sécurité : le mime_type stocké est détecté depuis le CONTENU RÉEL du fichier
     * (via finfo, à travers Symfony UploadedFile::getMimeType()), jamais depuis le
     * header Content-Type envoyé par le client (getClientMimeType()), qui est une
     * donnée falsifiable côté navigateur. La validation Laravel en amont (règle
     * `mimes:`) bloque déjà les fichiers dont le contenu ne correspond pas à
     * l'extension attendue ; ce choix évite en plus qu'une valeur de mime_type
     * incohérente ne soit persistée en base, ce qui fausserait l'affichage
     * public (filtrage image/PDF dans les vues, ex. show.blade.php).
     */
    public function attachUploadedFiles(array $files, string $storagePath, ?Closure $beforeCreate = null, array $thumbnails = [], ?Closure $thumbnailGenerator = null): void
    {
        $order = $this->media()->count();
        $thumbnailsByName = collect($thumbnails)->keyBy('name');
        $uploader = app(MediaUploader::class);

        foreach ($files as $file) {
            $media = $uploader->fromUpload(
                $file,
                $storagePath,
                [],
                function (string $path) use ($file, $storagePath, $beforeCreate, $thumbnailsByName, $thumbnailGenerator): array {
                    // Un hook peut retourner des attributs a ajouter au Media (ex : etat du traitement differe d'un PDF).
                    $fromBeforeCreate = $beforeCreate !== null ? $beforeCreate($path) : null;

                    $thumbnailPath = null;
                    $thumbnailData = $thumbnailsByName->get($file->getClientOriginalName())['thumbnail'] ?? null;
                    if ($thumbnailData && preg_match('/^data:image\/(\w+);base64,(.+)$/', $thumbnailData, $matches)) {
                        $thumbnailPath = $storagePath.'/thumbnails/'.uniqid('pdf_', true).'.'.$matches[1];
                        Storage::disk('public')->put($thumbnailPath, base64_decode($matches[2]));
                    }

                    // Si un generateur serveur est fourni (ex: miniature PDF apres filigrane),
                    // il prend le pas sur la miniature client (pdf.js), generee AVANT filigrane
                    // et donc jamais fiable pour un document filigrane.
                    if ($thumbnailGenerator !== null) {
                        $thumbnailPath = $thumbnailGenerator($path) ?? $thumbnailPath;
                    }

                    return ['thumbnail_path' => $thumbnailPath] + (is_array($fromBeforeCreate) ? $fromBeforeCreate : []);
                },
            );

            $this->media()->attach($media->id, ['order' => $order++]);
        }
    }

    /**
     * Reordonne la galerie du modele. Les ids recus (ordre du glisser-deposer)
     * peuvent ne couvrir qu'un groupe (images seules, PDF seuls) : ils reprennent
     * les places de ce groupe, les autres medias gardent leur position relative.
     * Les ids etrangers au modele sont ignores. Les positions sont renumerotees
     * de 0 a n-1, ce qui resorbe les doublons d'ordre.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorderMedia(array $orderedIds): void
    {
        $current = $this->media()->orderBy('media.id')->pluck('media.id')->map(fn ($id) => (int) $id)->all();
        $queue = array_values(array_intersect(array_unique(array_map('intval', $orderedIds)), $current));
        $subset = array_flip($queue);

        DB::transaction(function () use ($current, $queue, $subset): void {
            foreach ($current as $position => $mediaId) {
                $target = isset($subset[$mediaId]) ? array_shift($queue) : $mediaId;
                $this->media()->updateExistingPivot($target, ['order' => $position]);
            }
        });
    }

    public function detachOwnedMedia(array $mediaIds): void
    {
        $ownedIds = $this->media()->pluck('media.id')->all();
        foreach (array_intersect($mediaIds, $ownedIds) as $mediaId) {
            $this->media()->detach($mediaId);
            $media = Media::find($mediaId);
            if ($media && ! app(MediaOverviewService::class)->isInUse($media)) {
                $media->delete();
            }
        }
    }
}
