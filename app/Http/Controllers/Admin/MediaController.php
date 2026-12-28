<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\SiteSetting;
use App\Services\BlockMediaService;
use App\Services\MediaOverviewService;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    private function search(Request $request)
    {
        $term = trim($request->query('q', ''));

        return Media::query()
            ->with('mediables')
            ->when($term !== '', fn ($query) => Like::contains($query, 'original_name', $term))
            ->latest();
    }

    public function index(Request $request)
    {
        $media = $this->search($request)->paginate(24)->withQueryString();
        Media::preloadUsages($media->getCollection());

        return view('admin.media.index', [
            'media' => $media,
            'search' => trim($request->query('q', '')),
            'canDelete' => $request->user()->hasRole(UserRole::SuperAdmin),
        ]);
    }

    public function picker(Request $request)
    {
        $media = $this->search($request)
            ->paginate(30)
            ->through(fn (Media $item) => [
                'id' => $item->id,
                'url' => $item->thumbnail_url,
                'name' => $item->original_name,
                'mime' => $item->mime_type,
            ]);

        return response()->json($media);
    }

    /**
     * Envoi d'un fichier depuis le selecteur de la mediatheque (image ou video).
     * Renvoie l'element au format du selecteur. Le filigrane suit le choix de la
     * requete, a defaut le reglage par defaut du site.
     */
    public function store(Request $request, BlockMediaService $uploads): JsonResponse
    {
        // Le type annonce par le navigateur ne choisit que la regle a appliquer : mimes: et image
        // controlent le contenu reel du fichier.
        $file = $request->file('file');
        $isVideo = $file !== null && (str_starts_with((string) $file->getMimeType(), 'video/')
            || str_starts_with($file->getClientMimeType(), 'video/'));

        $request->validate([
            'file' => [
                'required', 'file',
                $isVideo ? 'mimes:mp4,webm' : 'image',
                'max:'.($isVideo ? config('media.max_video_upload_kb') : 5120),
            ],
            'apply_watermark' => 'nullable|boolean',
        ]);

        $settings = SiteSetting::current();
        $watermark = $request->has('apply_watermark')
            ? $request->boolean('apply_watermark')
            : (bool) ($isVideo ? $settings->video_watermark_default_enabled : $settings->image_watermark_default_enabled);

        $media = $isVideo
            ? $uploads->storeMedia($request->file('file'), 'video', ['apply_watermark' => $watermark])
            : $uploads->storeMedia($request->file('file'), 'image', watermark: $watermark);

        return response()->json([
            'id' => $media->id,
            'url' => $media->preview_url ?? '',
            'name' => $media->original_name,
            'mime' => $media->mime_type,
        ], 201);
    }

    public function destroy(Media $media, MediaOverviewService $overview): RedirectResponse
    {
        if ($overview->isInUse($media)) {
            return back()->withErrors(['media' => "Ce média est utilisé par un contenu : retirez-le d'abord."]);
        }

        $media->delete();

        return back()->with('success', 'Média supprimé.');
    }

    public function prune(MediaOverviewService $overview): RedirectResponse
    {
        $count = $overview->pruneUnused(MediaOverviewService::PRUNE_GRACE_MINUTES);

        return back()->with('success', $count === 0 ? 'Aucun média inutilisé à supprimer.' : "{$count} média(s) inutilisé(s) supprimé(s).");
    }
}
